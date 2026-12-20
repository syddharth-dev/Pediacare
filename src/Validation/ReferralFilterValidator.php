<?php

declare(strict_types=1);

namespace Pediacare\Validation;

use InvalidArgumentException;

/** Spec 002 §4.5: date range, purok, "referred to" text, Include archived, page. */
final class ReferralFilterValidator
{
    public function __construct(private readonly ReportFilterValidator $dates = new ReportFilterValidator())
    {
    }

    /** @return array{from: string, to: string, include_archived: string, purok_id: string, referred_to: string, page: string} */
    public function validate(array $input): array
    {
        $filters = $this->dates->validate($input);
        $purok = $input['purok_id'] ?? '';
        if (!is_string($purok) || ($purok !== '' && (preg_match('/\A[1-9][0-9]{0,9}\z/', $purok) !== 1 || (float) $purok > 4294967295))) {
            throw new InvalidArgumentException('Choose a valid purok or sitio.');
        }
        $place = $input['referred_to'] ?? '';
        if (!is_string($place) || !mb_check_encoding($place, 'UTF-8') || str_contains($place, "\0") || mb_strlen(trim($place)) > 100) {
            throw new InvalidArgumentException('Enter up to 100 characters for Referred to.');
        }
        $page = $input['page'] ?? '1';
        if (!is_string($page) || preg_match('/\A[1-9][0-9]{0,9}\z/', $page) !== 1 || (float) $page > 2147483647) {
            throw new InvalidArgumentException('Choose a valid page.');
        }

        return $filters + ['purok_id' => $purok, 'referred_to' => trim($place), 'page' => $page];
    }
}
