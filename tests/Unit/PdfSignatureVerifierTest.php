<?php

namespace Tests\Unit;

use App\Services\Signatures\PdfSignatureException;
use App\Services\Signatures\PdfSignatureVerifier;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PdfSignatureVerifierTest extends TestCase
{
    public function test_it_cryptographically_verifies_an_embedded_pdf_signature_and_certificate(): void
    {
        config()->set('annex.signature.openssl_binary', 'openssl');
        config()->set('annex.signature.allowed_issuers', ['DigiSign Test']);
        config()->set('annex.signature.intermediate_ca', '');

        $fixture = $this->signedPdf();
        config()->set('annex.signature.ca_bundle', $fixture['ca']);

        try {
            $result = (new PdfSignatureVerifier)->verify($fixture['pdf']);

            $this->assertSame('Test DigiSign Signer', $result['signer_name']);
            $this->assertStringContainsString('DigiSign Test', $result['issuer']);
        } finally {
            $this->removeFixture($fixture);
        }
    }

    public function test_it_rejects_a_pdf_modified_after_signing(): void
    {
        config()->set('annex.signature.openssl_binary', 'openssl');
        config()->set('annex.signature.allowed_issuers', ['DigiSign Test']);
        config()->set('annex.signature.intermediate_ca', '');

        $fixture = $this->signedPdf();
        config()->set('annex.signature.ca_bundle', $fixture['ca']);
        $tampered = substr_replace($fixture['pdf'], 'X', 10, 1);

        try {
            $this->expectException(PdfSignatureException::class);
            $this->expectExceptionMessage('integrity');
            (new PdfSignatureVerifier)->verify($tampered);
        } finally {
            $this->removeFixture($fixture);
        }
    }

    public function test_it_rejects_an_untrusted_self_signed_certificate_even_when_its_name_contains_digisign(): void
    {
        config()->set('annex.signature.openssl_binary', 'openssl');
        config()->set('annex.signature.allowed_issuers', ['DigiSign Test']);
        config()->set('annex.signature.intermediate_ca', '');

        $trusted = $this->signedPdf();
        $untrusted = $this->signedPdf(true);
        config()->set('annex.signature.ca_bundle', $trusted['ca']);

        try {
            $this->expectException(PdfSignatureException::class);
            $this->expectExceptionMessage('certificate-chain');
            (new PdfSignatureVerifier)->verify($untrusted['pdf']);
        } finally {
            $this->removeFixture($trusted);
            $this->removeFixture($untrusted);
        }
    }

    /** @return array{pdf: string, directory: string, ca: string, files: array<int, string>} */
    private function signedPdf(bool $selfSignedSigner = false): array
    {
        $directory = sys_get_temp_dir().'/necu-pdf-signature-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700, true);
        $rootKey = $directory.'/root-key.pem';
        $rootCertificate = $directory.'/root-certificate.pem';
        $key = $directory.'/signer-key.pem';
        $request = $directory.'/signer.csr';
        $certificate = $directory.'/certificate.pem';
        $content = $directory.'/content.bin';
        $signature = $directory.'/signature.der';
        $openssl = config('annex.signature.openssl_binary', 'openssl');

        try {
            $rootProcess = new Process([
                $openssl, 'req', '-x509', '-newkey', 'rsa:2048', '-nodes',
                '-subj', '/CN=DigiSign Test Root/O=DigiSign Test Authority',
                '-keyout', $rootKey, '-out', $rootCertificate, '-days', '1',
            ]);
            $rootProcess->mustRun();

            if ($selfSignedSigner) {
                $signerProcess = new Process([
                    $openssl, 'req', '-x509', '-newkey', 'rsa:2048', '-nodes',
                    '-subj', '/CN=Test DigiSign Signer/O=DigiSign Test Untrusted Authority',
                    '-keyout', $key, '-out', $certificate, '-days', '1',
                ]);
                $signerProcess->mustRun();
            } else {
                $requestProcess = new Process([
                    $openssl, 'req', '-new', '-newkey', 'rsa:2048', '-nodes',
                    '-subj', '/CN=Test DigiSign Signer/O=Test Company',
                    '-keyout', $key, '-out', $request,
                ]);
                $requestProcess->mustRun();

                $certificateProcess = new Process([
                    $openssl, 'x509', '-req', '-in', $request,
                    '-CA', $rootCertificate, '-CAkey', $rootKey, '-CAcreateserial',
                    '-out', $certificate, '-days', '1', '-sha256',
                ]);
                $certificateProcess->mustRun();
            }

            $placeholderLength = 32768;
            $template = "%%PDF-1.4\n1 0 obj\n<< /Type /Sig /Filter /Adobe.PPKLite /SubFilter /adbe.pkcs7.detached /ByteRange [0 %010d %010d %010d] /Contents <%s> >>\nendobj\n%%%%EOF\n";
            $placeholder = str_repeat('0', $placeholderLength);
            $draft = sprintf($template, 0, 0, 0, $placeholder);
            $firstLength = strpos($draft, '<'.$placeholder);
            $secondOffset = $firstLength + $placeholderLength + 2;
            $secondLength = strlen($draft) - $secondOffset;
            $pdf = sprintf($template, $firstLength, $secondOffset, $secondLength, $placeholder);
            $signedContent = substr($pdf, 0, $firstLength).substr($pdf, $secondOffset, $secondLength);
            file_put_contents($content, $signedContent);

            $sign = new Process([
                $openssl, 'cms', '-sign', '-binary', '-in', $content,
                '-signer', $certificate, '-inkey', $key, '-outform', 'DER', '-out', $signature,
                '-md', 'sha256', '-nosmimecap',
            ]);
            $sign->mustRun();
            $signatureHex = strtoupper(bin2hex(file_get_contents($signature)));
            $this->assertLessThanOrEqual($placeholderLength, strlen($signatureHex));

            return [
                'pdf' => substr_replace($pdf, str_pad($signatureHex, $placeholderLength, '0'), $firstLength + 1, $placeholderLength),
                'directory' => $directory,
                'ca' => $rootCertificate,
                'files' => [$rootKey, $rootCertificate, $directory.'/root-certificate.srl', $key, $request, $certificate, $content, $signature],
            ];
        } catch (\Throwable $exception) {
            $this->removeFixture([
                'directory' => $directory,
                'files' => [$rootKey, $rootCertificate, $directory.'/root-certificate.srl', $key, $request, $certificate, $content, $signature],
            ]);

            throw $exception;
        }
    }

    /** @param array{directory: string, files: array<int, string>} $fixture */
    private function removeFixture(array $fixture): void
    {
        foreach ($fixture['files'] as $file) {
            @unlink($file);
        }

        @rmdir($fixture['directory']);
    }
}
