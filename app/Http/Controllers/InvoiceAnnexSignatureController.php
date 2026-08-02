<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\Annexes\AnnexPdfGenerator;
use App\Services\Signatures\LocalPdfSigningException;
use App\Services\Signatures\LocalPkcs11PdfSigner;
use App\Services\Signatures\PdfSignatureException;
use App\Services\Signatures\PdfSignatureVerifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceAnnexSignatureController extends Controller
{
    public function signLocal(
        Request $request,
        Invoice $invoice,
        AnnexPdfGenerator $generator,
        LocalPkcs11PdfSigner $signer,
        PdfSignatureVerifier $verifier,
    ): RedirectResponse {
        $this->ensureOwnership($request, $invoice);
        abort_unless($invoice->annex_enabled, 404);

        if (! in_array($invoice->status, ['draft', 'failed', 'factureaza_draft'], true)) {
            return redirect()->route('invoices.annex.review', $invoice)->with('error', 'The annex cannot be signed after the invoice is emitted.');
        }

        $validation = Validator::make($request->only('token_pin'), [
            'token_pin' => ['required', 'string', 'min:1', 'max:128'],
        ]);

        if ($validation->fails()) {
            return redirect()->route('invoices.annex.review', $invoice)->withErrors($validation);
        }

        $pin = (string) $validation->validated()['token_pin'];
        $disk = Storage::disk('local');
        $unsignedPath = $generator->ensureGenerated($invoice, $request->user()->id);
        $temporaryDirectory = storage_path('app/private/signature-signing');

        if (! is_dir($temporaryDirectory) && ! mkdir($temporaryDirectory, 0700, true) && ! is_dir($temporaryDirectory)) {
            return redirect()->route('invoices.annex.review', $invoice)->with('error', 'The local signing workspace could not be created.');
        }

        $temporarySignedPath = $temporaryDirectory.'/'.Str::uuid().'.pdf';

        try {
            $signer->sign($disk->path($unsignedPath), $temporarySignedPath, $pin);
            $signedBytes = file_get_contents($temporarySignedPath);
            $unsignedBytes = $disk->get($unsignedPath);

            if ($signedBytes === false || ! str_starts_with($signedBytes, $unsignedBytes)) {
                throw new LocalPdfSigningException('The local signer returned a PDF that does not match this annex.');
            }

            $signature = $verifier->verify($signedBytes);
            $safeAnnexNumber = str_replace(['/', '\\'], '-', $invoice->annex_number);
            $this->storeVerifiedSignature(
                $invoice,
                $signedBytes,
                'anexa-'.$safeAnnexNumber.'-semnata.pdf',
                $signature,
            );
        } catch (LocalPdfSigningException|PdfSignatureException $exception) {
            $invoice->update([
                'annex_signature_status' => 'invalid',
                'annex_signature_error' => $exception->getMessage(),
            ]);

            return redirect()->route('invoices.annex.review', $invoice)->with('error', $exception->getMessage());
        } finally {
            @unlink($temporarySignedPath);
        }

        return redirect()->route('invoices.annex.review', $invoice)->with(
            'success',
            'The annex was signed with your DigiSign USB certificate and verified.',
        );
    }

    public function store(Request $request, Invoice $invoice, PdfSignatureVerifier $verifier): RedirectResponse
    {
        $this->ensureOwnership($request, $invoice);
        abort_unless($invoice->annex_enabled, 404);

        if (! in_array($invoice->status, ['draft', 'failed', 'factureaza_draft'], true)) {
            return redirect()->route('invoices.annex.review', $invoice)->with('error', 'The annex signature cannot be replaced after the invoice is emitted.');
        }

        $request->validate([
            'signed_annex' => ['required', 'file', 'mimes:pdf', 'max:'.config('annex.signature.max_upload_kb')],
        ]);

        $disk = Storage::disk('local');

        if (blank($invoice->annex_unsigned_pdf_path) || ! $disk->exists($invoice->annex_unsigned_pdf_path)) {
            throw ValidationException::withMessages([
                'signed_annex' => 'Download the annex PDF from this page before uploading its DigiSign-signed version.',
            ]);
        }

        $signedBytes = file_get_contents($request->file('signed_annex')->getRealPath());
        $unsignedBytes = $disk->get($invoice->annex_unsigned_pdf_path);

        if ($signedBytes === false || ! str_starts_with($signedBytes, $unsignedBytes)) {
            throw ValidationException::withMessages([
                'signed_annex' => 'The signed PDF does not match the annex generated for this invoice. Sign the downloaded original without editing or printing it first.',
            ]);
        }

        try {
            $signature = $verifier->verify($signedBytes);
        } catch (PdfSignatureException $exception) {
            $invoice->update([
                'annex_signature_status' => 'invalid',
                'annex_signature_error' => $exception->getMessage(),
            ]);

            throw ValidationException::withMessages(['signed_annex' => $exception->getMessage()]);
        }

        $this->storeVerifiedSignature(
            $invoice,
            $signedBytes,
            $request->file('signed_annex')->getClientOriginalName(),
            $signature,
        );

        return redirect()->route('invoices.annex.review', $invoice)->with(
            'success',
            'The DigiSign PDF signature was verified and attached to this invoice.',
        );
    }

    public function download(Request $request, Invoice $invoice): StreamedResponse
    {
        $this->ensureOwnership($request, $invoice);
        $disk = Storage::disk('local');
        abort_unless(filled($invoice->annex_signed_pdf_path) && $disk->exists($invoice->annex_signed_pdf_path), 404);

        return $disk->download(
            $invoice->annex_signed_pdf_path,
            $invoice->annex_signed_pdf_original_name ?: 'anexa-semnata.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }

    private function ensureOwnership(Request $request, Invoice $invoice): void
    {
        abort_unless($invoice->user_id === $request->user()->id, 404);
    }

    /** @param array{signer_name: string, serial: string|null, issuer: string, valid_from: mixed, valid_to: mixed} $signature */
    private function storeVerifiedSignature(Invoice $invoice, string $signedBytes, string $originalName, array $signature): void
    {
        $path = 'annexes/'.$invoice->user_id.'/signed/invoice-'.$invoice->id.'-annex-signed.pdf';
        Storage::disk('local')->put($path, $signedBytes);

        $invoice->update([
            'annex_signed_pdf_path' => $path,
            'annex_signed_pdf_original_name' => $originalName,
            'annex_signature_status' => 'verified',
            'annex_signature_provider' => config('annex.signature.provider'),
            'annex_signer_name' => $signature['signer_name'],
            'annex_signer_serial' => $signature['serial'],
            'annex_certificate_issuer' => $signature['issuer'],
            'annex_certificate_valid_from' => $signature['valid_from'],
            'annex_certificate_valid_to' => $signature['valid_to'],
            'annex_signature_verified_at' => now(),
            'annex_signature_error' => null,
        ]);
    }
}
