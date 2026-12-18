<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Normalizes user input typed with a Persian or Arabic keyboard layout:
 * Persian/Arabic-Indic digits become Latin digits and the Arabic letters
 * «ي» and «ك» become their Persian forms «ی» and «ک».
 *
 * Numbers, barcodes and dates are therefore always received in one form,
 * whatever layout the keyboard or barcode scanner was set to. Secrets such as
 * passwords and API keys are left untouched so they are used exactly as typed.
 */
class PersianInput implements FilterInterface
{
    private const SKIPPED_KEY_PATTERN = '/pass|pwd|secret|token|key|csrf/i';

    public function before(RequestInterface $request, $arguments = null)
    {
        if (!$request instanceof IncomingRequest) {
            return null;
        }

        helper('jalali');

        foreach (['get', 'post'] as $method) {
            $values = $request->fetchGlobal($method);

            if (!is_array($values) || $values === []) {
                continue;
            }

            $normalized = $this->normalize($values);
            $request->setGlobal($method, $normalized);

            if ($method === 'get') {
                $_GET = $normalized;
            } else {
                $_POST = $normalized;
            }
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }

    private function normalize(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match(self::SKIPPED_KEY_PATTERN, $key)) {
                continue;
            }

            if (is_array($value)) {
                $values[$key] = $this->normalize($value);
            } elseif (is_string($value)) {
                $values[$key] = normalize_persian_text($value);
            }
        }

        return $values;
    }
}
