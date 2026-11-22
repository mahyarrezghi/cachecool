<?php

namespace App\Services\Sites;

use App\Support\Settings;

class NativeCertificateProbe implements CertificateProbe
{
    public function hasValidCertificate(string $domain): bool
    {
        $host = (string) (Settings::get('tls_probe_host') ?: config('sites.tls_probe_host') ?: $domain);
        $port = (int) (Settings::get('tls_probe_port') ?? config('sites.tls_probe_port', 443));

        $context = stream_context_create([
            'ssl' => [
                'SNI_enabled' => true,
                'peer_name' => $domain,
                'verify_peer' => true,
                'verify_peer_name' => true,
                'capture_peer_cert' => true,
            ],
        ]);

        $client = @stream_socket_client(
            'ssl://'.$host.':'.$port,
            $errorCode,
            $errorMessage,
            5,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if (! is_resource($client)) {
            return false;
        }

        $params = stream_context_get_params($client);
        fclose($client);

        $certificate = $params['options']['ssl']['peer_certificate'] ?? null;

        if (! $certificate) {
            return false;
        }

        $parsed = openssl_x509_parse($certificate);

        return is_array($parsed) && (int) ($parsed['validTo_time_t'] ?? 0) > time();
    }
}
