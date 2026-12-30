<?php

namespace App\Filament\Pages;

use App\Services\BookingSlotService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;

class BookingAvailability extends Page
{
    public string $start_time = '10:00';
    public string $end_time = '19:30';
    public int $duration = 15;
    public int $buffer = 60;
    public int $days_ahead = 7;
    public bool $skip_weekends = true;

    public array $slotsByDay = [];

    protected string $view = 'filament.pages.booking-availability';

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-clock';
    }

    public static function getNavigationLabel(): string
    {
        return 'Availability';
    }

    public static function getNavigationSort(): ?int
    {
        return 4;
    }

    public function getTitle(): string
    {
        return 'Meeting Availability & Slots';
    }

    public function mount(BookingSlotService $slotService): void
    {
        $config = $slotService->getScheduleConfig();
        $this->start_time = $config['start_time'];
        $this->end_time = $config['end_time'];
        $this->duration = $config['duration'];
        $this->buffer = $config['buffer'];
        $this->days_ahead = $config['days_ahead'];
        $this->skip_weekends = $config['skip_weekends'];

        $this->refreshSlots($slotService);
    }

    public function saveSettings(BookingSlotService $slotService): void
    {
        $slotService->saveScheduleConfig([
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'duration' => $this->duration,
            'buffer' => $this->buffer,
            'days_ahead' => $this->days_ahead,
            'skip_weekends' => $this->skip_weekends,
        ]);

        Cache::forget('google_slots');
        $this->refreshSlots($slotService);

        Notification::make()
            ->title('Availability settings saved')
            ->success()
            ->send();
    }

    public function toggleSlot(string $slotKey, BookingSlotService $slotService): void
    {
        $isBlocked = $slotService->toggleSlot($slotKey);
        Cache::forget('google_slots');
        $this->refreshSlots($slotService);

        Notification::make()
            ->title($isBlocked ? 'Slot marked as Booked / Off' : 'Slot marked as Available')
            ->success()
            ->send();
    }

    private function refreshSlots(BookingSlotService $slotService): void
    {
        $tz = config('app.timezone', 'Asia/Karachi');
        $this->slotsByDay = $slotService->buildSlots($tz, [], true);
    }
}
