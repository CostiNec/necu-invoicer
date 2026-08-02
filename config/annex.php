<?php

return [
    'provider_name' => env('ANNEX_PROVIDER_NAME', 'NECU UP S.R.L.'),
    'default_number_prefix' => env('ANNEX_DEFAULT_NUMBER_PREFIX', 'ANX'),
    'default_payment_days' => (int) env('ANNEX_DEFAULT_PAYMENT_DAYS', 5),
    'default_copies' => (int) env('ANNEX_DEFAULT_COPIES', 2),
    'task_import' => [
        'max_upload_kb' => (int) env('ANNEX_TASK_IMPORT_MAX_MB', 5) * 1024,
        'max_json_characters' => (int) env('ANNEX_TASK_IMPORT_MAX_JSON_KB', 256) * 1024,
        'max_tasks' => (int) env('ANNEX_TASK_IMPORT_MAX_TASKS', 50),
    ],
    'signature' => [
        'provider' => env('ANNEX_SIGNATURE_PROVIDER', 'digisign_usb'),
        'required' => env('ANNEX_REQUIRE_QUALIFIED_SIGNATURE', true),
        'max_upload_kb' => (int) env('ANNEX_SIGNATURE_MAX_MB', 20) * 1024,
        'openssl_binary' => env('ANNEX_OPENSSL_BINARY', 'openssl'),
        'ca_bundle' => env('ANNEX_SIGNATURE_CA_BUNDLE', 'resources/certificates/digisign-root-ca.crt'),
        'intermediate_ca' => env('ANNEX_SIGNATURE_INTERMEDIATE_CA', 'resources/certificates/digisign-qualified-ca-class-3-2017.crt'),
        'allowed_issuers' => array_values(array_filter(array_map(
            'trim',
            explode(',', env('ANNEX_SIGNATURE_ALLOWED_ISSUERS', 'DigiSign')),
        ))),
        'local_signing' => [
            'enabled' => env('ANNEX_LOCAL_SIGNING_ENABLED', true),
            'python_binary' => env('ANNEX_LOCAL_SIGNING_PYTHON', '.venv/bin/python'),
            'script' => env('ANNEX_LOCAL_SIGNING_SCRIPT', 'scripts/sign_pdf_pkcs11.py'),
            'pkcs11_module' => env('ANNEX_PKCS11_MODULE', '/usr/local/lib/libeTPkcs11.dylib'),
            'token_label' => env('ANNEX_PKCS11_TOKEN_LABEL'),
            'certificate_label' => env('ANNEX_PKCS11_CERTIFICATE_LABEL'),
            'timeout' => (int) env('ANNEX_LOCAL_SIGNING_TIMEOUT', 120),
        ],
    ],
];
