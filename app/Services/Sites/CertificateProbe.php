<?php

namespace App\Services\Sites;

interface CertificateProbe
{
    public function hasValidCertificate(string $domain): bool;
}
