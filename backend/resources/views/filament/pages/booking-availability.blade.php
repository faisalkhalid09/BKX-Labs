<x-filament-panels::page>
    <style>
        .bkx-avail-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1rem;
        }
        .bkx-field label {
            display: block;
            font-size: 0.875rem;
            font-weight: 500;
            margin-bottom: 0.375rem;
        }
        .bkx-field input[type="time"],
        .bkx-field input[type="number"] {
            width: 100%;
            padding: 0.5rem 0.75rem;
            border-radius: 0.5rem;
            border: 1px solid rgba(148, 163, 184, 0.35);
            background: rgba(15, 23, 42, 0.04);
            font-size: 0.875rem;
        }
        .dark .bkx-field input[type="time"],
        .dark .bkx-field input[type="number"] {
            background: rgba(255, 255, 255, 0.05);
            border-color: rgba(255, 255, 255, 0.15);
            color: #f8fafc;
        }
        .bkx-day-block {
            padding: 1rem 0;
            border-bottom: 1px solid rgba(148, 163, 184, 0.2);
        }
        .bkx-day-block:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }
        .bkx-day-title {
            font-size: 0.9rem;
            font-weight: 600;
            margin-bottom: 0.65rem;
        }
        .bkx-slots-wrap {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        .bkx-slot-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.45rem 0.85rem;
            border-radius: 0.5rem;
            font-size: 0.8rem;
            font-weight: 600;
            border: 1px solid transparent;
            cursor: pointer;
            transition: opacity 0.15s ease;
        }
        .bkx-slot-pill:hover {
            opacity: 0.85;
        }
        .bkx-slot-available {
            background: rgba(16, 185, 129, 0.14);
            border-color: rgba(16, 185, 129, 0.4);
            color: #059669;
        }
        .dark .bkx-slot-available {
            color: #34d399;
        }
        .bkx-slot-off {
            background: rgba(239, 68, 68, 0.14);
            border-color: rgba(239, 68, 68, 0.4);
            color: #dc2626;
        }
        .dark .bkx-slot-off {
            color: #f87171;
        }
        .bkx-slot-booked {
            background: rgba(245, 158, 11, 0.16);
            border-color: rgba(245, 158, 11, 0.45);
            color: #d97706;
            cursor: default;
        }
        .dark .bkx-slot-booked {
            color: #fbbf24;
        }
    </style>

    <div style="display: grid; gap: 1.5rem;">
        <x-filament::section
            heading="Working Hours & Slot Settings (Asia/Karachi)"
            description="Configure your daily booking window, slot length, and buffer between meetings."
        >
            <form wire:submit="saveSettings" style="display: grid; gap: 1rem;">
                <div class="bkx-avail-grid">
                    <div class="bkx-field">
                        <label>Start Time</label>
                        <input type="time" wire:model="start_time" required />
                    </div>

                    <div class="bkx-field">
                        <label>End Time</label>
                        <input type="time" wire:model="end_time" required />
                    </div>

                    <div class="bkx-field">
                        <label>Slot Duration (mins)</label>
                        <input type="number" min="5" max="180" wire:model="duration" required />
                    </div>

                    <div class="bkx-field">
                        <label>Buffer Between Slots (mins)</label>
                        <input type="number" min="0" max="240" wire:model="buffer" required />
                    </div>

                    <div class="bkx-field">
                        <label>Days Ahead</label>
                        <input type="number" min="1" max="30" wire:model="days_ahead" required />
                    </div>

                    <div class="bkx-field" style="display: flex; align-items: flex-end; padding-bottom: 0.45rem;">
                        <label style="display: inline-flex; align-items: center; gap: 0.5rem; margin: 0; cursor: pointer;">
                            <input type="checkbox" wire:model="skip_weekends" />
                            Skip Weekends (Sat / Sun)
                        </label>
                    </div>
                </div>

                <div>
                    <x-filament::button type="submit">
                        Save Schedule Settings
                    </x-filament::button>
                </div>
            </form>
        </x-filament::section>

        <x-filament::section
            heading="Slot Overrides"
            description="Click any available slot to turn it Off (visitors will see it as Booked). Click an Off slot to reopen it."
        >
            @forelse($slotsByDay as $date => $slots)
                <div class="bkx-day-block">
                    <div class="bkx-day-title">
                        {{ \Carbon\Carbon::parse($date)->format('D, M j, Y') }}
                    </div>
                    <div class="bkx-slots-wrap">
                        @foreach($slots as $slot)
                            @if($slot['booked_by_meeting'])
                                <span class="bkx-slot-pill bkx-slot-booked">
                                    {{ $slot['time_label'] }} · Booked (Meeting)
                                </span>
                            @elseif($slot['manually_off'])
                                <button
                                    type="button"
                                    wire:click="toggleSlot('{{ $slot['slot_key'] }}')"
                                    class="bkx-slot-pill bkx-slot-off"
                                >
                                    {{ $slot['time_label'] }} · Off
                                </button>
                            @else
                                <button
                                    type="button"
                                    wire:click="toggleSlot('{{ $slot['slot_key'] }}')"
                                    class="bkx-slot-pill bkx-slot-available"
                                >
                                    {{ $slot['time_label'] }} · Available
                                </button>
                            @endif
                        @endforeach
                    </div>
                </div>
            @empty
                <p style="font-size: 0.875rem; opacity: 0.7;">No slots configured for the selected range.</p>
            @endforelse
        </x-filament::section>
    </div>
</x-filament-panels::page>
