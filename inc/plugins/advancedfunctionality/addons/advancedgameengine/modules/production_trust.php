<?php

if (!defined('IN_MYBB')) {
    exit;
}

// Shipped and reviewed with AGE, never supplied by a candidate release.
final class AF_AGE_ProductionTrust
{
    public const REVISION = 1;
    public const POLICY_ROOT = null; // Replace with the independently verified public key during owner bootstrap.
    public const REVOCATIONS_CHECKED_AT = '2026-12-07T00:00:00Z';
    public const INSTALL_WINDOW = 30 * 86400;
    public const INSTALLED_WINDOW = 180 * 86400;
    public const MINIMUM = '0.1.0';
    public const KEYS = [
        'ed25519-86490b3c081b4b8463d9d26e239b9b67099dff0ee2baa69aaebc3a0912c4e704' => [
            'public_key_base64' => 'GCgl8Nm13Pkf2Vy1mPGcSNN1ZEUjITlB2hjGkWJ9YiQ=',
            'not_before' => '2026-12-07T00:00:00Z',
            'not_after' => null,
        ],
    ];
    public const REVOKED = [];
}
