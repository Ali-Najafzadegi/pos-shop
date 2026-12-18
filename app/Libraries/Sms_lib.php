<?php

namespace app\Libraries;

use Config\OSPOS;
use Config\Services;
use Throwable;

/**
 * SMS library
 *
 * Sends text messages through Kavenegar (kavenegar.com), a widely used Iranian
 * SMS gateway. Settings → Messages:
 *  - SMS API key     (msg_pwd, stored encrypted)
 *  - Sender line     (msg_src), e.g. 10004346; leave empty to use the account's default line
 *
 * Same endpoint as Kavenegar's official PHP client (github.com/kavenegar/kavenegar-php):
 * POST https://api.kavenegar.com/v1/{API-KEY}/sms/send.json with receptor, sender and message.
 */
class Sms_lib
{
    private const KAVENEGAR_URL = 'https://api.kavenegar.com/v1/%s/sms/send.json';

    /**
     * Sends a message to one or more phone numbers (comma separated).
     * Example of use: $response = sendSMS('09121234567', 'Your order is ready');
     */
    public function sendSMS(string $phone, string $message): bool
    {
        $config = config(OSPOS::class)->settings;

        $apiKey = (string) ($config['msg_pwd'] ?? '');
        if ($apiKey !== '' && checkEncryption()) {
            try {
                $apiKey = Services::encrypter()->decrypt($apiKey);
            } catch (Throwable $e) {
                log_message('error', 'SMS API key decryption failed: ' . $e->getMessage());

                return false;
            }
        }

        $receptors = $this->normalizePhones($phone);
        $message = trim(html_entity_decode($message, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $sender = trim((string) ($config['msg_src'] ?? ''));

        if ($apiKey === '' || $receptors === [] || $message === '') {
            return false;
        }

        $parameters = [
            'receptor' => implode(',', $receptors),
            'message'  => $message,
        ];

        if ($sender !== '' && ctype_digit(to_latin_digits($sender))) {
            $parameters['sender'] = to_latin_digits($sender);
        }

        try {
            $response = Services::curlrequest(['timeout' => 20, 'http_errors' => false])
                ->post(sprintf(self::KAVENEGAR_URL, rawurlencode(trim($apiKey))), ['form_params' => $parameters]);

            $result = json_decode((string) $response->getBody());
            $status = (int) ($result->return->status ?? 0);

            if ($status !== 200) {
                log_message('error', 'Kavenegar SMS failed: ' . ($result->return->message ?? 'HTTP ' . $response->getStatusCode()));

                return false;
            }

            return true;
        } catch (Throwable $e) {
            log_message('error', 'Kavenegar SMS request failed: ' . $e->getMessage());

            return false;
        }
    }

    /**
     * Splits a comma separated list into clean phone numbers (Latin digits, leading zero kept).
     *
     * @return string[]
     */
    private function normalizePhones(string $phones): array
    {
        $numbers = [];

        foreach (preg_split('/[,،;\s]+/u', to_latin_digits(html_entity_decode($phones))) as $phone) {
            $phone = preg_replace('/[^\d+]/', '', $phone);

            if ($phone !== '' && strlen(ltrim($phone, '+')) >= 7) {
                $numbers[] = $phone;
            }
        }

        return array_values(array_unique($numbers));
    }
}
