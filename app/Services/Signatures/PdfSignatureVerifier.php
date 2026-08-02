<?php

namespace App\Services\Signatures;

use Illuminate\Support\Carbon;
use Symfony\Component\Process\Process;

class PdfSignatureVerifier
{
    /**
     * @return array{signer_name: string, serial: string|null, issuer: string, valid_from: Carbon, valid_to: Carbon}
     */
    public function verify(string $pdf): array
    {
        if (! str_starts_with($pdf, '%PDF-')) {
            throw new PdfSignatureException('The uploaded file is not a valid PDF document.');
        }

        preg_match_all(
            '/\/ByteRange\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s*\]/',
            $pdf,
            $matches,
            PREG_SET_ORDER,
        );

        if ($matches === []) {
            throw new PdfSignatureException('No embedded PDF digital signature was found. Sign the downloaded PDF using DigiSigner ONE or Adobe Certificate Signing.');
        }

        $lastError = null;

        foreach (array_reverse($matches) as $match) {
            try {
                return $this->verifyByteRange($pdf, array_map('intval', array_slice($match, 1, 4)));
            } catch (PdfSignatureException $exception) {
                $lastError = $exception;
            }
        }

        throw $lastError ?? new PdfSignatureException('The embedded PDF signature could not be verified.');
    }

    /**
     * @param  array{int, int, int, int}  $range
     * @return array{signer_name: string, serial: string|null, issuer: string, valid_from: Carbon, valid_to: Carbon}
     */
    private function verifyByteRange(string $pdf, array $range): array
    {
        [$firstOffset, $firstLength, $secondOffset, $secondLength] = $range;
        $pdfLength = strlen($pdf);

        if ($firstOffset !== 0 || $firstLength <= 0 || $secondOffset <= $firstLength || $secondLength <= 0 || $secondOffset + $secondLength > $pdfLength) {
            throw new PdfSignatureException('The PDF signature has an invalid ByteRange.');
        }

        $signatureGap = substr($pdf, $firstLength, $secondOffset - $firstLength);

        if (! preg_match('/<([A-Fa-f0-9\s]+)>/s', $signatureGap, $contentsMatch)) {
            throw new PdfSignatureException('The PDF signature container is malformed.');
        }

        $hex = preg_replace('/\s+/', '', $contentsMatch[1]);
        $signature = $hex !== null ? hex2bin($hex) : false;

        if ($signature === false) {
            throw new PdfSignatureException('The PDF signature container could not be decoded.');
        }

        $signature = rtrim($signature, "\0");
        $signedContent = substr($pdf, 0, $firstLength).substr($pdf, $secondOffset, $secondLength);
        $temporaryDirectory = storage_path('app/private/signature-verification');

        if (! is_dir($temporaryDirectory) && ! mkdir($temporaryDirectory, 0700, true) && ! is_dir($temporaryDirectory)) {
            throw new PdfSignatureException('The signature verification workspace could not be created.');
        }

        $token = bin2hex(random_bytes(12));
        $signaturePath = $temporaryDirectory.'/'.$token.'.p7s';
        $contentPath = $temporaryDirectory.'/'.$token.'.bin';
        $certificatePath = $temporaryDirectory.'/'.$token.'.pem';

        try {
            file_put_contents($signaturePath, $signature, LOCK_EX);
            file_put_contents($contentPath, $signedContent, LOCK_EX);

            $caBundle = $this->certificatePath('ca_bundle', true);
            $intermediateCa = $this->certificatePath('intermediate_ca');
            $arguments = [
                config('annex.signature.openssl_binary'),
                'cms',
                '-verify',
                '-binary',
                '-inform',
                'DER',
                '-in',
                $signaturePath,
                '-content',
                $contentPath,
                '-CAfile',
                $caBundle,
                '-purpose',
                'any',
                '-signer',
                $certificatePath,
                '-out',
                '/dev/null',
            ];

            if ($intermediateCa !== null) {
                array_splice($arguments, -4, 0, ['-certfile', $intermediateCa]);
            }

            $verify = new Process($arguments);
            $verify->setTimeout(15);
            $verify->run();

            if (! $verify->isSuccessful()) {
                throw new PdfSignatureException('The PDF signature failed its cryptographic integrity or trusted DigiSign certificate-chain check.');
            }

            if (! is_file($certificatePath)) {
                throw new PdfSignatureException('The signer certificate could not be extracted from the PDF signature.');
            }

            $certificateBundle = file_get_contents($certificatePath);

            if ($certificateBundle === false || ! preg_match('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $certificateBundle, $certificateMatch)) {
                throw new PdfSignatureException('The signer certificate is missing from the PDF signature.');
            }

            $certificate = openssl_x509_parse($certificateMatch[0]);

            if ($certificate === false) {
                throw new PdfSignatureException('The signer certificate could not be parsed.');
            }

            $issuer = $this->distinguishedName($certificate['issuer'] ?? []);
            $allowedIssuers = config('annex.signature.allowed_issuers', []);
            $issuerAllowed = collect($allowedIssuers)->contains(
                fn (string $allowed): bool => $allowed !== '' && str_contains(mb_strtolower($issuer), mb_strtolower($allowed)),
            );

            if (! $issuerAllowed) {
                throw new PdfSignatureException('The signature is valid, but its certificate was not issued by the configured DigiSign authority.');
            }

            $validFrom = Carbon::createFromTimestampUTC((int) ($certificate['validFrom_time_t'] ?? 0));
            $validTo = Carbon::createFromTimestampUTC((int) ($certificate['validTo_time_t'] ?? 0));

            if (now()->lt($validFrom) || now()->gt($validTo)) {
                throw new PdfSignatureException('The DigiSign certificate is not currently valid.');
            }

            return [
                'signer_name' => (string) data_get($certificate, 'subject.CN', 'Unknown signer'),
                'serial' => isset($certificate['serialNumberHex']) ? (string) $certificate['serialNumberHex'] : null,
                'issuer' => $issuer,
                'valid_from' => $validFrom,
                'valid_to' => $validTo,
            ];
        } finally {
            @unlink($signaturePath);
            @unlink($contentPath);
            @unlink($certificatePath);
        }
    }

    /** @param array<string, string|array<string>> $name */
    private function distinguishedName(array $name): string
    {
        return collect($name)
            ->map(fn (string|array $value, string $key): string => $key.'='.(is_array($value) ? implode('+', $value) : $value))
            ->implode(', ');
    }

    private function certificatePath(string $key, bool $required = false): ?string
    {
        $configuredPath = trim((string) config('annex.signature.'.$key, ''));

        if ($configuredPath === '') {
            if ($required) {
                throw new PdfSignatureException('The trusted DigiSign certificate bundle is not configured.');
            }

            return null;
        }

        $path = str_starts_with($configuredPath, DIRECTORY_SEPARATOR)
            ? $configuredPath
            : base_path($configuredPath);

        if (! is_file($path) || ! is_readable($path)) {
            throw new PdfSignatureException('A configured DigiSign certificate-chain file is missing or unreadable.');
        }

        return $path;
    }
}
