#!/usr/bin/env python3
"""Sign one PDF with the first matching certificate on a local PKCS#11 token."""

import argparse
import json
import sys
from pathlib import Path

import pkcs11
from asn1crypto import x509
from pkcs11 import Attribute, ObjectClass
from pyhanko.keys import load_cert_from_pemder
from pyhanko.pdf_utils.incremental_writer import IncrementalPdfFileWriter
from pyhanko.pdf_utils.text import TextBoxStyle
from pyhanko.sign import signers
from pyhanko.sign.fields import SigFieldSpec, SigSeedSubFilter
from pyhanko.sign.pkcs11 import PKCS11Signer
from pyhanko.stamp import TextStampStyle


class LocalSigningError(Exception):
    def __init__(self, code: str, message: str):
        super().__init__(message)
        self.code = code
        self.message = message


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser()
    parser.add_argument("--module", required=True)
    parser.add_argument("--input", required=True)
    parser.add_argument("--output", required=True)
    parser.add_argument("--token-label")
    parser.add_argument("--certificate-label")
    parser.add_argument("--intermediate-certificate")
    parser.add_argument("--allowed-issuer", action="append", default=[])
    return parser.parse_args()


def attribute_value(obj, attribute, default=None):
    try:
        return obj[attribute]
    except (KeyError, pkcs11.PKCS11Error):
        return default


def choose_token(module_path: str, token_label: str | None):
    library = pkcs11.lib(module_path)
    tokens = []

    for slot in library.get_slots(token_present=True):
        try:
            token = slot.get_token()
        except pkcs11.PKCS11Error:
            continue

        if token_label and token.label.strip() != token_label.strip():
            continue

        tokens.append(token)

    if not tokens:
        if token_label:
            raise LocalSigningError(
                "token_not_found",
                f"Connect the DigiSign USB token labelled '{token_label}' and try again.",
            )

        raise LocalSigningError(
            "token_not_found",
            "Connect your DigiSign USB token and try again.",
        )

    if len(tokens) > 1 and not token_label:
        raise LocalSigningError(
            "multiple_tokens",
            "More than one cryptographic token is connected. Disconnect the token you do not want to use.",
        )

    return tokens[0]


def certificate_key_usage(certificate: x509.Certificate) -> set[str]:
    try:
        return set(certificate.key_usage_value.native or [])
    except (ValueError, TypeError):
        return set()


def choose_certificate(session, certificate_label: str | None, allowed_issuers: list[str]):
    private_key_ids = {
        attribute_value(key, Attribute.ID)
        for key in session.get_objects(
            {
                Attribute.CLASS: ObjectClass.PRIVATE_KEY,
                Attribute.SIGN: True,
            }
        )
    }
    private_key_ids.discard(None)
    candidates = []

    for cert_object in session.get_objects({Attribute.CLASS: ObjectClass.CERTIFICATE}):
        cert_id = attribute_value(cert_object, Attribute.ID)
        cert_label = str(attribute_value(cert_object, Attribute.LABEL, "")).strip()
        cert_bytes = attribute_value(cert_object, Attribute.VALUE)

        if cert_id not in private_key_ids or not cert_bytes:
            continue

        if certificate_label and cert_label != certificate_label.strip():
            continue

        certificate = x509.Certificate.load(cert_bytes)
        issuer = certificate.issuer.human_friendly
        issuer_allowed = not allowed_issuers or any(
            allowed.lower() in issuer.lower() for allowed in allowed_issuers if allowed
        )
        usage = certificate_key_usage(certificate)
        signing_usage = bool({"digital_signature", "non_repudiation"} & usage) or not usage
        score = (int(issuer_allowed), int(signing_usage), certificate.not_valid_after)
        candidates.append((score, certificate, cert_id, cert_label, issuer))

    candidates.sort(key=lambda candidate: candidate[0], reverse=True)

    if not candidates:
        if certificate_label:
            raise LocalSigningError(
                "certificate_not_found",
                f"No signing certificate labelled '{certificate_label}' was found on the token.",
            )

        raise LocalSigningError(
            "certificate_not_found",
            "No certificate with a matching private signing key was found on the DigiSign token.",
        )

    score, certificate, cert_id, cert_label, issuer = candidates[0]

    if allowed_issuers and not score[0]:
        raise LocalSigningError(
            "issuer_not_allowed",
            "The connected token does not contain a certificate issued by the configured DigiSign authority.",
        )

    if not score[1]:
        raise LocalSigningError(
            "certificate_not_for_signing",
            "The DigiSign certificate on the token is not enabled for document signing.",
        )

    return certificate, cert_id, cert_label, issuer


def visible_signature_field() -> SigFieldSpec:
    return SigFieldSpec(
        sig_field_name="DigiSignSignature",
        readable_field_name="Semnatura digitala DigiSign",
        on_page=-1,
        box=(65, 90, 310, 165),
    )


def visible_signature_style() -> TextStampStyle:
    return TextStampStyle(
        border_width=1,
        border_color=(0.12, 0.42, 0.72),
        text_box_style=TextBoxStyle(
            font_size=7,
            leading=9,
            text_color=(0.05, 0.20, 0.35),
        ),
        stamp_text=(
            "SEMNAT DIGITAL\n"
            "%(signer)s\n"
            "Data: %(ts)s\n"
            "Click pentru verificarea semnaturii"
        ),
        timestamp_format="%d.%m.%Y %H:%M %Z",
    )


def sign_pdf_file(input_path: Path, output_path: Path, signer) -> None:
    metadata = signers.PdfSignatureMetadata(
        field_name="DigiSignSignature",
        md_algorithm="sha256",
        reason="Semnare electronica anexa",
        location="Romania",
        subfilter=SigSeedSubFilter.PADES,
    )
    pdf_signer = signers.PdfSigner(
        metadata,
        signer,
        stamp_style=visible_signature_style(),
        new_field_spec=visible_signature_field(),
    )
    output_path.parent.mkdir(parents=True, exist_ok=True)

    with input_path.open("rb") as input_stream, output_path.open("wb") as output_stream:
        writer = IncrementalPdfFileWriter(input_stream)
        pdf_signer.sign_pdf(writer, output=output_stream)


def sign(args: argparse.Namespace, pin: str) -> dict:
    module_path = Path(args.module).expanduser().resolve()
    input_path = Path(args.input).expanduser().resolve()
    output_path = Path(args.output).expanduser().resolve()

    if not module_path.is_file():
        raise LocalSigningError(
            "module_missing",
            f"The SafeNet PKCS#11 module was not found at {module_path}.",
        )

    if not input_path.is_file():
        raise LocalSigningError("input_missing", "The annex PDF to sign was not found.")

    token = choose_token(str(module_path), args.token_label)

    try:
        session = token.open(user_pin=pin)
    except pkcs11.PinIncorrect as exception:
        raise LocalSigningError("incorrect_pin", "The token PIN is incorrect.") from exception
    except pkcs11.PinLocked as exception:
        raise LocalSigningError(
            "pin_locked",
            "The token PIN is locked. Use the SafeNet utility or contact DigiSign support.",
        ) from exception

    try:
        certificate, cert_id, cert_label, issuer = choose_certificate(
            session,
            args.certificate_label,
            args.allowed_issuer,
        )
        ca_chain = set()

        if args.intermediate_certificate:
            intermediate_path = Path(args.intermediate_certificate).expanduser().resolve()
            if intermediate_path.is_file():
                ca_chain.add(load_cert_from_pemder(str(intermediate_path)))

        signer = PKCS11Signer(
            session,
            signing_cert=certificate,
            key_id=cert_id,
            cert_id=cert_id,
            ca_chain=ca_chain,
            embed_roots=False,
            other_certs_to_pull=None,
        )
        sign_pdf_file(input_path, output_path, signer)

        return {
            "ok": True,
            "token_label": token.label.strip(),
            "certificate_label": cert_label,
            "signer_name": certificate.subject.human_friendly,
            "issuer": issuer,
        }
    finally:
        session.close()


def main() -> int:
    args = parse_args()
    pin = sys.stdin.read().rstrip("\r\n")

    if not pin:
        print(json.dumps({"ok": False, "code": "pin_required", "message": "Enter the USB token PIN."}))
        return 2

    try:
        result = sign(args, pin)
    except LocalSigningError as exception:
        result = {"ok": False, "code": exception.code, "message": exception.message}
    except pkcs11.PinIncorrect:
        result = {"ok": False, "code": "incorrect_pin", "message": "The token PIN is incorrect."}
    except pkcs11.PinLocked:
        result = {"ok": False, "code": "pin_locked", "message": "The token PIN is locked."}
    except pkcs11.TokenNotPresent:
        result = {"ok": False, "code": "token_removed", "message": "The DigiSign USB token was removed while signing."}
    except pkcs11.PKCS11Error as exception:
        result = {
            "ok": False,
            "code": "pkcs11_error",
            "message": f"The DigiSign token could not sign the annex ({type(exception).__name__}).",
        }
    except Exception as exception:
        result = {
            "ok": False,
            "code": "signing_failed",
            "message": f"The annex could not be signed ({type(exception).__name__}).",
        }

    print(json.dumps(result, ensure_ascii=False))
    return 0 if result.get("ok") else 1


if __name__ == "__main__":
    sys.exit(main())
