<?php

declare(strict_types=1);

namespace Pediacare\Validation;

use DateTimeImmutable;
use InvalidArgumentException;

/** Spec 002 §4.3: allergies, conditions/diagnoses and medications. */
final class MedicalRecordValidator
{
    public const TYPES = [
        'allergies' => ['singular' => 'allergy', 'label' => 'Allergies'],
        'conditions' => ['singular' => 'condition', 'label' => 'Conditions and diagnoses'],
        'medications' => ['singular' => 'medication', 'label' => 'Medications'],
    ];

    public const ALLERGY_TYPES = ['FOOD' => 'Food', 'DRUG' => 'Drug', 'OTHER' => 'Other'];
    public const SEVERITIES = ['MILD' => 'Mild', 'MODERATE' => 'Moderate', 'SEVERE' => 'Severe'];
    public const CONDITION_STATUSES = ['ACTIVE' => 'Active', 'RESOLVED' => 'Resolved'];

    /** Form fields per type, in display order. */
    public const FIELDS = [
        'allergies' => ['allergen', 'allergy_type', 'reaction', 'severity', 'noted_on'],
        'conditions' => ['name', 'diagnosed_on', 'status', 'notes'],
        'medications' => ['medicine', 'dose', 'frequency', 'start_date', 'end_date', 'prescribed_by'],
    ];

    public static function isType(string $type): bool
    {
        return isset(self::TYPES[$type]);
    }

    /** @return array<string, string|null> */
    public function validate(string $type, array $input, ?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('today');

        return match ($type) {
            'allergies' => [
                'allergen' => $this->text($input['allergen'] ?? '', 'Allergen', 255, true),
                'allergy_type' => $this->choice($input['allergy_type'] ?? null, self::ALLERGY_TYPES, 'allergy type'),
                'reaction' => $this->text($input['reaction'] ?? '', 'Reaction', 65535, false, true),
                'severity' => $this->choice($input['severity'] ?? null, self::SEVERITIES, 'severity'),
                'noted_on' => $this->date($input['noted_on'] ?? '', 'Date noted', $today, false),
            ],
            'conditions' => [
                'name' => $this->text($input['name'] ?? '', 'Condition or diagnosis', 255, true),
                'diagnosed_on' => $this->date($input['diagnosed_on'] ?? '', 'Date diagnosed', $today, false),
                'status' => $this->choice($input['status'] ?? null, self::CONDITION_STATUSES, 'status'),
                'notes' => $this->text($input['notes'] ?? '', 'Notes', 65535, false, true),
            ],
            'medications' => $this->medication($input, $today),
            default => throw new InvalidArgumentException('Choose allergies, conditions or medications.'),
        };
    }

    /** Dates in a validated record, for the on-or-after-birth check. */
    public static function dates(string $type, array $data): array
    {
        $fields = ['allergies' => ['noted_on'], 'conditions' => ['diagnosed_on'],
            'medications' => ['start_date', 'end_date']][$type] ?? [];

        return array_values(array_filter(array_map(static fn (string $field): ?string => $data[$field] ?? null, $fields)));
    }

    private function medication(array $input, DateTimeImmutable $today): array
    {
        $data = [
            'medicine' => $this->text($input['medicine'] ?? '', 'Medicine', 255, true),
            'dose' => $this->text($input['dose'] ?? '', 'Dose', 100, true),
            'frequency' => $this->text($input['frequency'] ?? '', 'How often', 100, true),
            // A prescription can be planned ahead, so start and end dates are not limited to today.
            'start_date' => $this->date($input['start_date'] ?? '', 'Start date', null, true),
            'end_date' => $this->date($input['end_date'] ?? '', 'End date', null, false),
            'prescribed_by' => $this->text($input['prescribed_by'] ?? '', 'Prescribed by', 255),
        ];
        if ($data['end_date'] !== null && $data['end_date'] < $data['start_date']) {
            throw new InvalidArgumentException('End date must be on or after the start date.');
        }

        return $data;
    }

    private function choice(mixed $value, array $options, string $label): string
    {
        if (!is_string($value) || !isset($options[$value])) {
            throw new InvalidArgumentException('Choose a valid ' . $label . '.');
        }

        return $value;
    }

    private function text(mixed $value, string $label, int $limit, bool $required = false, bool $bytes = false): ?string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            throw new InvalidArgumentException('Enter valid text for ' . $label . '.');
        }
        $value = trim($value);
        if ($required && $value === '') {
            throw new InvalidArgumentException('Enter ' . $label . '.');
        }
        if (($bytes ? strlen($value) : mb_strlen($value)) > $limit) {
            throw new InvalidArgumentException('Enter ' . $label . ' within the ' . $limit
                . ($bytes ? '-byte' : '-character') . ' limit.');
        }

        return $value === '' ? null : $value;
    }

    private function date(mixed $value, string $label, ?DateTimeImmutable $notAfter, bool $required): ?string
    {
        if ($value === '' && !$required) {
            return null;
        }
        if (!is_string($value) || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $value) !== 1) {
            throw new InvalidArgumentException('Enter a valid ' . $label . '.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value || $value < '1000-01-01' || $value > '9999-12-31') {
            throw new InvalidArgumentException('Enter a valid ' . $label . '.');
        }
        if ($notAfter !== null && $value > $notAfter->format('Y-m-d')) {
            throw new InvalidArgumentException('Enter ' . $label . ' on or before today.');
        }

        return $value;
    }
}
