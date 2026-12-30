<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\Setting;
use Carbon\Carbon;

class BookingSlotService
{
    public const DEFAULT_CONFIG = [
        'start_time' => '10:00',
        'end_time' => '19:30',
        'duration' => 15,
        'buffer' => 60,
        'days_ahead' => 7,
        'skip_weekends' => true,
    ];

    public function getScheduleConfig(): array
    {
        $raw = Setting::get('booking_schedule_config');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        if (!is_array($decoded)) {
            return self::DEFAULT_CONFIG;
        }

        return [
            'start_time' => preg_match('/^\d{2}:\d{2}$/', (string) ($decoded['start_time'] ?? '')) ? $decoded['start_time'] : self::DEFAULT_CONFIG['start_time'],
            'end_time' => preg_match('/^\d{2}:\d{2}$/', (string) ($decoded['end_time'] ?? '')) ? $decoded['end_time'] : self::DEFAULT_CONFIG['end_time'],
            'duration' => max(5, min(180, (int) ($decoded['duration'] ?? self::DEFAULT_CONFIG['duration']))),
            'buffer' => max(0, min(240, (int) ($decoded['buffer'] ?? self::DEFAULT_CONFIG['buffer']))),
            'days_ahead' => max(1, min(30, (int) ($decoded['days_ahead'] ?? self::DEFAULT_CONFIG['days_ahead']))),
            'skip_weekends' => (bool) ($decoded['skip_weekends'] ?? self::DEFAULT_CONFIG['skip_weekends']),
        ];
    }

    public function saveScheduleConfig(array $config): void
    {
        $clean = [
            'start_time' => preg_match('/^\d{2}:\d{2}$/', (string) ($config['start_time'] ?? '')) ? $config['start_time'] : self::DEFAULT_CONFIG['start_time'],
            'end_time' => preg_match('/^\d{2}:\d{2}$/', (string) ($config['end_time'] ?? '')) ? $config['end_time'] : self::DEFAULT_CONFIG['end_time'],
            'duration' => max(5, min(180, (int) ($config['duration'] ?? self::DEFAULT_CONFIG['duration']))),
            'buffer' => max(0, min(240, (int) ($config['buffer'] ?? self::DEFAULT_CONFIG['buffer']))),
            'days_ahead' => max(1, min(30, (int) ($config['days_ahead'] ?? self::DEFAULT_CONFIG['days_ahead']))),
            'skip_weekends' => (bool) ($config['skip_weekends'] ?? self::DEFAULT_CONFIG['skip_weekends']),
        ];

        Setting::set('booking_schedule_config', json_encode($clean));
    }

    public function getBlockedSlots(): array
    {
        $raw = Setting::get('booking_blocked_slots');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? array_values(array_unique(array_filter($decoded, 'is_string'))) : [];
    }

    public function toggleSlot(string $slotKey): bool
    {
        $todayPrefix = Carbon::now($this->appTimezone())->subDay()->format('Y-m-d');
        $blocked = array_values(array_filter(
            $this->getBlockedSlots(),
            fn (string $k) => substr($k, 0, 10) >= $todayPrefix
        ));

        if (in_array($slotKey, $blocked, true)) {
            $blocked = array_values(array_diff($blocked, [$slotKey]));
            $isBlocked = false;
        } else {
            $blocked[] = $slotKey;
            $isBlocked = true;
        }

        Setting::set('booking_blocked_slots', json_encode($blocked));

        return $isBlocked;
    }

    public function slotKey(Carbon $dt): string
    {
        return $dt->copy()->setTimezone($this->appTimezone())->format('Y-m-d H:i');
    }

    public function isSlotUnavailable(Carbon $startTime): bool
    {
        $key = $this->slotKey($startTime);
        if (in_array($key, $this->getBlockedSlots(), true)) {
            return true;
        }

        $appTime = $startTime->copy()->setTimezone($this->appTimezone());
        return Lead::whereBetween('meeting_time', [
            $appTime->copy()->subMinute(),
            $appTime->copy()->addMinute(),
        ])->exists();
    }

    public function buildSlots(string $timezone, array $busyTimes = [], bool $includePast = false): array
    {
        $config = $this->getScheduleConfig();
        $blockedSet = array_flip($this->getBlockedSlots());

        [$startHour, $startMinute] = array_map('intval', explode(':', $config['start_time']));
        [$endHour, $endMinute] = array_map('intval', explode(':', $config['end_time']));
        $duration = $config['duration'];
        $buffer = $config['buffer'];
        $daysAhead = $config['days_ahead'];
        $skipWeekends = $config['skip_weekends'];

        $appTz = $this->appTimezone();
        $rangeStart = Carbon::now($appTz)->startOfDay();
        $rangeEnd = Carbon::now($appTz)->addDays($daysAhead)->endOfDay();

        $leadBookedSet = [];
        $leads = Lead::whereBetween('meeting_time', [$rangeStart, $rangeEnd])->get(['meeting_time']);
        foreach ($leads as $lead) {
            if ($lead->meeting_time) {
                $leadBookedSet[$this->slotKey(Carbon::parse($lead->meeting_time))] = true;
            }
        }

        $slotsByDay = [];
        $cutoff = Carbon::now($appTz)->addHour();

        for ($i = 0; $i < $daysAhead; $i++) {
            $day = Carbon::now($appTz)->addDays($i);
            if ($skipWeekends && $day->isWeekend()) {
                continue;
            }

            $slotStart = $day->copy()->setTime($startHour, $startMinute);
            $dayEnd = $day->copy()->setTime($endHour, $endMinute);

            while ($slotStart->copy()->addMinutes($duration)->lte($dayEnd)) {
                $slotEnd = $slotStart->copy()->addMinutes($duration);

                if (!$includePast && $slotStart->lte($cutoff)) {
                    $slotStart->addMinutes($duration + $buffer);
                    continue;
                }

                $key = $this->slotKey($slotStart);
                $isManuallyOff = isset($blockedSet[$key]);
                $isLeadBooked = isset($leadBookedSet[$key]);

                $isGoogleBusy = false;
                foreach ($busyTimes as $busy) {
                    $busyStart = Carbon::parse($busy->getStart());
                    $busyEnd = Carbon::parse($busy->getEnd());
                    if ($slotStart->lt($busyEnd) && $slotEnd->gt($busyStart)) {
                        $isGoogleBusy = true;
                        break;
                    }
                }

                $displayStart = $slotStart->copy()->setTimezone($timezone);
                $displayEnd = $slotEnd->copy()->setTimezone($timezone);

                $slotsByDay[$displayStart->format('Y-m-d')][] = [
                    'start' => $displayStart->toIso8601String(),
                    'end' => $displayEnd->toIso8601String(),
                    'time_label' => $displayStart->format('h:i A'),
                    'slot_key' => $key,
                    'booked' => $isManuallyOff || $isLeadBooked || $isGoogleBusy,
                    'manually_off' => $isManuallyOff,
                    'booked_by_meeting' => $isLeadBooked || $isGoogleBusy,
                ];

                $slotStart->addMinutes($duration + $buffer);
            }
        }

        return $slotsByDay;
    }

    private function appTimezone(): string
    {
        return 'Asia/Karachi';
    }
}
