<?php

declare(strict_types=1);

/** Strict calendar-date utilities. No process timezone changes. */
final class DateHelper
{
    private const MONTHS = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    private const DAYS = [1=>'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'];

    /** Strings: yyyy-MM-dd, yyyyMMdd, dd-MM-yyyy, dd/MM/yyyy. */
    public static function parse(string|DateTimeInterface $value, ?DateTimeZone $timezone = null): DateTimeImmutable
    {
        if ($value instanceof DateTimeInterface) {
            $date = DateTimeImmutable::createFromInterface($value);
            if ($timezone !== null) {
                $date = $date->setTimezone($timezone);
            }
            $value = $date->format('Y-m-d');
            $timezone ??= $date->getTimezone();
        }
        $timezone ??= new DateTimeZone('Asia/Jakarta');
        $format = match (true) {
            preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $value) === 1 => 'Y-m-d',
            preg_match('/\A[0-9]{8}\z/', $value) === 1 => 'Ymd',
            preg_match('/\A[0-9]{2}-[0-9]{2}-[0-9]{4}\z/', $value) === 1 => 'd-m-Y',
            preg_match('/\A[0-9]{2}\/[0-9]{2}\/[0-9]{4}\z/', $value) === 1 => 'd/m/Y',
            default => throw new InvalidArgumentException('Unsupported date format.'),
        };
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value, $timezone);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] || $errors['error_count']))
            || $date->format($format) !== $value || (int)$date->format('Y') < 1) {
            throw new InvalidArgumentException('Invalid calendar date.');
        }
        return $date;
    }

    public static function isValid(string $value): bool
    {
        try { self::parse($value); return true; } catch (InvalidArgumentException) { return false; }
    }

    public static function format(string|DateTimeInterface $value, string $format = 'Y-m-d'): string
    {
        return self::parse($value)->format($format);
    }

    public static function toCore(string|DateTimeInterface $value): string { return self::format($value, 'Ymd'); }
    public static function day(string|DateTimeInterface $value): int { return (int)self::format($value, 'd'); }
    public static function month(string|DateTimeInterface $value): int { return (int)self::format($value, 'm'); }
    public static function year(string|DateTimeInterface $value): int { return (int)self::format($value, 'Y'); }
    public static function monthName(string|DateTimeInterface $value): string { return self::MONTHS[self::month($value)]; }
    public static function dayName(string|DateTimeInterface $value): string { return self::DAYS[(int)self::format($value, 'N')]; }

    public static function indonesia(string|DateTimeInterface $value, bool $withDay = false): string
    {
        $d = self::parse($value);
        return ($withDay ? self::dayName($d) . ', ' : '') . $d->format('j') . ' ' . self::monthName($d) . ' ' . $d->format('Y');
    }

    public static function terbilang(string|DateTimeInterface $value): string
    {
        $d = self::parse($value);
        return self::words(self::day($d)) . ' ' . strtolower(self::monthName($d)) . ' ' . self::words(self::year($d));
    }

    private static function words(int $n): string
    {
        $a = ['nol','satu','dua','tiga','empat','lima','enam','tujuh','delapan','sembilan','sepuluh','sebelas'];
        if ($n < 12) { return $a[$n]; }
        if ($n < 20) { return $a[$n-10] . ' belas'; }
        [$base,$unit,$special] = match (true) {
            $n < 100 => [10,'puluh',null], $n < 1000 => [100,'ratus','seratus'], default => [1000,'ribu','seribu'],
        };
        $q = intdiv($n,$base); $r = $n % $base;
        return ($q === 1 && $special !== null ? $special : self::words($q).' '.$unit) . ($r ? ' '.self::words($r) : '');
    }

    public static function addDays(string|DateTimeInterface $value, int $days): DateTimeImmutable
    {
        if ($days < -3652058 || $days > 3652058) { throw new InvalidArgumentException('Day offset too large.'); }
        return self::parse(self::parse($value)->modify(sprintf('%+d days', $days)));
    }

    /** Clamp day to last valid day of target month, e.g. Jan 31 -> Feb 28. */
    public static function addMonths(string|DateTimeInterface $value, int $months): DateTimeImmutable
    {
        $d = self::parse($value);
        if ($months < -119987 || $months > 119987) { throw new InvalidArgumentException('Month offset too large.'); }
        $index = ((int)$d->format('Y')-1)*12 + (int)$d->format('n')-1 + $months;
        if ($index < 0 || $index >= 9999*12) { throw new InvalidArgumentException('Date out of range.'); }
        $first = self::parse(sprintf('%04d-%02d-01', intdiv($index,12)+1, $index%12+1), $d->getTimezone());
        return $first->setDate((int)$first->format('Y'), (int)$first->format('n'), min((int)$d->format('j'), (int)$first->format('t')));
    }

    /** Signed difference in calendar days, ignoring elapsed-hour DST differences. */
    public static function daysBetween(string|DateTimeInterface $from, string|DateTimeInterface $to): int
    {
        $utc = new DateTimeZone('UTC');
        $a = self::parse(self::format($from),$utc); $b = self::parse(self::format($to),$utc);
        return (int)$a->diff($b)->format('%r%a');
    }

    public static function startOfMonth(string|DateTimeInterface $value): DateTimeImmutable
    {
        $d = self::parse($value); return $d->setDate((int)$d->format('Y'),(int)$d->format('n'),1);
    }
    public static function endOfMonth(string|DateTimeInterface $value): DateTimeImmutable
    {
        $d = self::parse($value); return $d->setDate((int)$d->format('Y'),(int)$d->format('n'),(int)$d->format('t'));
    }
}
