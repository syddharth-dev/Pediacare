<?php

declare(strict_types=1);

namespace Pediacare\Validation;

use DateTimeImmutable;
use InvalidArgumentException;
use Pediacare\Domain\Enums\AppointmentStatus;

final class AppointmentValidator
{
    /** @return array{doctor_id: int, scheduled_at: string, reason: string, notes: ?string} */
    public function booking(array $input, ?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('today');
        $doctor = $input['doctor_id'] ?? null;
        if (!is_string($doctor) || preg_match('/\A[1-9][0-9]{0,9}\z/', $doctor) !== 1 || (float) $doctor > 4294967295) {
            throw new InvalidArgumentException('Choose a doctor.');
        }
        $date = $this->date($input['scheduled_date'] ?? null, 'appointment date');
        // Walk-ins may be booked for earlier today, but not for a past day.
        if ($date < $today->format('Y-m-d')) {
            throw new InvalidArgumentException('Choose today or a later date for the appointment.');
        }
        $time = $input['scheduled_time'] ?? null;
        if (!is_string($time) || preg_match('/\A([01][0-9]|2[0-3]):[0-5][0-9]\z/', $time) !== 1) {
            throw new InvalidArgumentException('Enter a valid appointment time.');
        }

        return ['doctor_id' => (int) $doctor, 'scheduled_at' => $date . ' ' . $time . ':00',
            'reason' => $this->text($input['reason'] ?? '', 'Reason', 255, true),
            'notes' => $this->text($input['notes'] ?? '', 'Notes', 65535, false, true)];
    }

    /** Only Cancelled and No-show are set by hand; Completed is set by recording the visit. */
    public function manualStatus(array $input): AppointmentStatus
    {
        $status = AppointmentStatus::tryFrom(is_string($input['status'] ?? null) ? $input['status'] : '');
        if (!in_array($status, [AppointmentStatus::CANCELLED, AppointmentStatus::NO_SHOW], true)) {
            throw new InvalidArgumentException('Choose Cancelled or No-show.');
        }

        return $status;
    }

    /** @return array{date: string, doctor_id: string, status: string, page: int} */
    public function filters(array $query, ?DateTimeImmutable $today = null): array
    {
        $date = $query['date'] ?? '';
        $date = $date === '' ? ($today ?? new DateTimeImmutable('today'))->format('Y-m-d') : $this->date($date, 'date');
        $doctor = $query['doctor_id'] ?? '';
        if (!is_string($doctor) || ($doctor !== '' && (preg_match('/\A[1-9][0-9]{0,9}\z/', $doctor) !== 1 || (float) $doctor > 4294967295))) {
            throw new InvalidArgumentException('Choose a valid doctor.');
        }
        $status = $query['status'] ?? '';
        if (!is_string($status) || ($status !== '' && AppointmentStatus::tryFrom($status) === null)) {
            throw new InvalidArgumentException('Choose a valid status.');
        }
        $page = $query['page'] ?? '1';
        if (!is_string($page) || preg_match('/\A[1-9][0-9]{0,5}\z/', $page) !== 1) {
            throw new InvalidArgumentException('Choose a valid page.');
        }

        return ['date' => $date, 'doctor_id' => $doctor, 'status' => $status, 'page' => (int) $page];
    }

    private function date(mixed $value, string $label): string
    {
        if (!is_string($value) || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $value) !== 1) {
            throw new InvalidArgumentException('Enter a valid ' . $label . '.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value || $value < '1000-01-01' || $value > '9999-12-31') {
            throw new InvalidArgumentException('Enter a valid ' . $label . '.');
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
            throw new InvalidArgumentException('Enter ' . $label . ' within the ' . $limit . ($bytes ? '-byte' : '-character') . ' limit.');
        }

        return $value === '' ? null : $value;
    }
}
