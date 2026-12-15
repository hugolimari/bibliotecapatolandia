<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UrlPortadaValida implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        $limpia = trim($value);

        if (self::esRutaLocalSegura($limpia)) {
            return;
        }

        if (self::esUrlExternaSegura($limpia)) {
            return;
        }

        $fail('La URL de portada debe ser una ruta local válida o una URL pública http/https.');
    }

    public static function esRutaLocalSegura(string $ruta): bool
    {
        if (
            str_contains($ruta, '..')
            || str_contains($ruta, '\\')
            || str_contains($ruta, "\0")
            || preg_match('/%2e|%2f|%5c/i', $ruta) === 1
        ) {
            return false;
        }

        return preg_match('/^\/(?:portadas|storage\/portadas)\/[A-Za-z0-9._-]+\.(?:jpg|jpeg|png|webp)$/i', $ruta) === 1;
    }

    public static function esUrlExternaSegura(string $url): bool
    {
        if (
            str_contains($url, '\\')
            || str_contains($url, "\0")
            || preg_match('/^https?:\/\//i', $url) !== 1
            || filter_var($url, FILTER_VALIDATE_URL) === false
        ) {
            return false;
        }

        $partes = parse_url($url);
        if (! is_array($partes)) {
            return false;
        }

        $esquema = strtolower((string) ($partes['scheme'] ?? ''));
        if (! in_array($esquema, ['http', 'https'], true)) {
            return false;
        }

        if (isset($partes['user']) || isset($partes['pass'])) {
            return false;
        }

        $host = strtolower(trim((string) ($partes['host'] ?? ''), '[]'));
        if ($host === '') {
            return false;
        }

        if (
            $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
            || $host === '0.0.0.0'
        ) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return self::esIpPublica($host);
        }

        // Si el DNS resuelve IPs, ninguna puede ser privada, loopback o reservada.
        $ipsV4 = @gethostbynamel($host);
        if (is_array($ipsV4)) {
            foreach ($ipsV4 as $ip) {
                if (! self::esIpPublica($ip)) {
                    return false;
                }
            }
        }

        if (function_exists('dns_get_record')) {
            $registrosV6 = @dns_get_record($host, DNS_AAAA);
            if (is_array($registrosV6)) {
                foreach ($registrosV6 as $registro) {
                    $ipv6 = $registro['ipv6'] ?? null;
                    if (is_string($ipv6) && ! self::esIpPublica($ipv6)) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    public static function esIpPublica(string $ip): bool
    {
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $matches) === 1) {
            $ip = $matches[1];
        }

        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }
}
