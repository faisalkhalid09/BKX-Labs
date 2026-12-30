<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <h3 class="text-base font-semibold text-gray-900 dark:text-white mb-4">Working Hours &amp; Slot Settings ({{ config('app.timezone', 'Asia/Karachi') }})</h3>

            <form wire:submit="saveSettings" class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Start Time</label>
                    <input type="time" wire:model="start_time" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm" required />
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">End Time</label>
                    <input type="time" wire:model="end_time" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm" required />
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Slot Duration (mins)</label>
                    <input type="number" min="5" max="180" wire:model="duration" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm" required />
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Buffer Between Slots (mins)</label>
                    <input type="number" min="0" max="240" wire:model="buffer" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm" required />
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Days Ahead</label>
                    <input type="number" min="1" max="30" wire:model="days_ahead" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm" required />
                </div>

                <div class="flex items-end pb-2">
                    <label class="inline-flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300 cursor-pointer">
                        <input type="checkbox" wire:model="skip_weekends" class="rounded border-gray-300 text-primary-600" />
                        Skip Weekends (Sat / Sun)
                    </label>
                </div>

                <div class="sm:col-span-3 pt-2">
                    <x-filament::button type="submit">
                        Save Schedule Settings
                    </x-filament::button>
                </div>
            </form>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <h3 class="text-base font-semibold text-gray-900 dark:text-white mb-1">Slot Overrides</h3>
            <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Click any slot to toggle it Off (shows as Booked to visitors) or Available.</p>

            <div class="space-y-5">
                @forelse($slotsByDay as $date => $slots)
                    <div class="border-t border-gray-100 pt-4 first:border-t-0 first:pt-0 dark:border-gray-800">
                        <div class="text-sm font-semibold text-gray-800 dark:text-gray-200 mb-2">
                            {{ \Carbon\Carbon::parse($date)->format('D, M j, Y') }}
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @foreach($slots as $slot)
                                @if($slot['booked_by_meeting'])
                                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-300">
                                        {{ $slot['time_label'] }} · Booked (Meeting)
                                    </span>
                                @elseif($slot['manually_off'])
                                    <button
                                        type="button"
                                        wire:click="toggleSlot('{{ $slot['slot_key'] }}')"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-red-300 bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-100 dark:border-red-800 dark:bg-red-950 dark:text-red-300"
                                    >
                                        {{ $slot['time_label'] }} · Off
                                    </button>
                                @else
                                    <button
                                        type="button"
                                        wire:click="toggleSlot('{{ $slot['slot_key'] }}')"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                                    >
                                        {{ $slot['time_label'] }} · Available
                                    </button>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">No slots configured for the selected range.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-filament-panels::page>
