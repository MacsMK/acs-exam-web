<?php

declare(strict_types=1);

namespace App\Rules;

use Egulias\EmailValidator\Validation\DNSCheckValidation;
use Egulias\EmailValidator\Validation\DNSGetRecordWrapper;

/** Comprueba los registros DNS del dominio del correo sin recurrir a sus dominios padres. */
class ExactEmailDomain extends DNSCheckValidation
{
    public function __construct(private readonly DNSGetRecordWrapper $resolver)
    {
        parent::__construct($resolver);
    }

    protected function checkDns($host): bool
    {
        $domain = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);

        if ($domain === false) {
            return false;
        }

        $domain = rtrim($domain, '.');
        $records = $this->resolver->getRecords($domain, DNS_MX | DNS_A);

        if ($records->withError()) {
            return false;
        }

        $mailOrAddressRecords = $records->getRecords();

        foreach ($mailOrAddressRecords as $record) {
            // Un MX vacío o nulo indica explícitamente que el dominio no recibe correo.
            if ($record['type'] === 'MX' && in_array($record['target'] ?? '', ['', '.'], true)) {
                return false;
            }
        }

        return $mailOrAddressRecords !== [] || $this->resolver->getRecords($domain, DNS_AAAA)->getRecords() !== [];
    }
}
