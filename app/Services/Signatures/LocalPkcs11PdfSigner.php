<?php

namespace App\Services\Signatures;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class LocalPkcs11PdfSigner
{
    /** @return array<string, mixed> */
    public function sign(string $inputPath, string $outputPath, #[\SensitiveParameter] string $pin): array
    {
        if (! config('annex.signature.local_signing.enabled')) {
            throw new LocalPdfSigningException('Local certificate signing is disabled.');
        }

        $python = $this->configuredPath('python_binary');
        $script = $this->configuredPath('script');
        $module = $this->configuredPath('pkcs11_module', false);
        $intermediate = $this->configuredPath('intermediate_ca', false, 'annex.signature');
        $arguments = [
            $python,
            $script,
            '--module',
            $module,
            '--input',
            $inputPath,
            '--output',
            $outputPath,
        ];

        if (filled(config('annex.signature.local_signing.token_label'))) {
            array_push($arguments, '--token-label', (string) config('annex.signature.local_signing.token_label'));
        }

        if (filled(config('annex.signature.local_signing.certificate_label'))) {
            array_push($arguments, '--certificate-label', (string) config('annex.signature.local_signing.certificate_label'));
        }

        if ($intermediate !== '') {
            array_push($arguments, '--intermediate-certificate', $intermediate);
        }

        foreach (config('annex.signature.allowed_issuers', []) as $issuer) {
            array_push($arguments, '--allowed-issuer', (string) $issuer);
        }

        $process = new Process($arguments, base_path());
        $process->setInput($pin);
        $process->setTimeout((float) config('annex.signature.local_signing.timeout', 120));
        try {
            $process->run();
        } catch (ProcessTimedOutException $exception) {
            throw new LocalPdfSigningException('The DigiSign token did not finish signing in time.', previous: $exception);
        }
        $result = json_decode(trim($process->getOutput()), true);

        if (! $process->isSuccessful() || ! is_array($result) || ! ($result['ok'] ?? false)) {
            $message = is_array($result) && filled($result['message'] ?? null)
                ? (string) $result['message']
                : 'The local DigiSign process could not sign the annex.';

            throw new LocalPdfSigningException($message);
        }

        if (! is_file($outputPath) || filesize($outputPath) === 0) {
            throw new LocalPdfSigningException('The DigiSign process did not produce a signed PDF.');
        }

        return $result;
    }

    private function configuredPath(string $key, bool $mustExist = true, string $prefix = 'annex.signature.local_signing'): string
    {
        $configured = trim((string) config($prefix.'.'.$key, ''));

        if ($configured === '') {
            throw new LocalPdfSigningException('A required local signing path is not configured.');
        }

        $path = str_starts_with($configured, DIRECTORY_SEPARATOR)
            ? $configured
            : base_path($configured);

        if ($mustExist && ! is_file($path)) {
            throw new LocalPdfSigningException('A required local signing component is missing: '.$path);
        }

        return $path;
    }
}
