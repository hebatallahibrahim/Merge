@php
    $gift = $this->donation();
    $project = $this->selectedProject();
    $workStatus = $project ? \App\Domain\Project\Support\WorkStatus::of($project) : null;
    $donorType = \App\Filament\Resources\Donations\Schemas\DonationForm::DONOR_TYPES[$gift->donor_type] ?? null;
@endphp

<x-filament-panels::page>
    <div class="grid gap-6 lg:grid-cols-3">
        {{-- The email --}}
        <div class="lg:col-span-2">
            <x-filament::section>
                {{ $this->form }}
            </x-filament::section>
        </div>

        {{-- What the email is about --}}
        <div class="grid content-start gap-6">
            <x-filament::section>
                <div class="flex items-start gap-3">
                    <div class="rounded-lg bg-primary-50 p-2 text-primary-600 dark:bg-primary-500/10">
                        <x-filament::icon icon="heroicon-o-gift" class="h-6 w-6" />
                    </div>
                    <div class="min-w-0">
                        <div class="text-base font-semibold">{{ $gift->reference }}</div>
                        <div class="text-sm text-gray-500 dark:text-gray-400">{{ $gift->sponsorshipItem?->external_name ?? '—' }}</div>
                    </div>
                </div>
            </x-filament::section>

            <x-filament::section icon="heroicon-o-user" heading="Donor Information">
                <dl class="grid grid-cols-3 gap-x-3 gap-y-2 text-sm">
                    <dt class="text-gray-500 dark:text-gray-400">Name</dt>
                    <dd class="col-span-2">{{ $gift->donor_name ?: '—' }}</dd>
                    <dt class="text-gray-500 dark:text-gray-400">Type</dt>
                    <dd class="col-span-2">
                        @if ($donorType)
                            <x-filament::badge color="info" class="w-fit">{{ $donorType }}</x-filament::badge>
                        @else
                            —
                        @endif
                    </dd>
                    <dt class="text-gray-500 dark:text-gray-400">Email</dt>
                    <dd class="col-span-2 break-all">{{ $gift->donor_email ?: '—' }}</dd>
                    <dt class="text-gray-500 dark:text-gray-400">Phone</dt>
                    <dd class="col-span-2">{{ $gift->donor_phone ?: '—' }}</dd>
                </dl>
            </x-filament::section>

            <x-filament::section icon="heroicon-o-square-3-stack-3d" heading="Project Information">
                @if ($project)
                    <dl class="grid grid-cols-3 gap-x-3 gap-y-2 text-sm">
                        <dt class="text-gray-500 dark:text-gray-400">Project</dt>
                        <dd class="col-span-2">
                            <x-filament::link :href="\App\Filament\Resources\Projects\ProjectResource::getUrl('view', ['record' => $project])">
                                {{ $project->project_id }}
                            </x-filament::link>
                        </dd>
                        <dt class="text-gray-500 dark:text-gray-400">Type</dt>
                        <dd class="col-span-2">{{ $project->wellType?->name ?? '—' }}</dd>
                        <dt class="text-gray-500 dark:text-gray-400">Location</dt>
                        <dd class="col-span-2">{{ collect([$project->village, $project->region?->name, $project->country?->name])->filter()->implode(', ') ?: '—' }}</dd>
                        <dt class="text-gray-500 dark:text-gray-400">Stage</dt>
                        <dd class="col-span-2"><x-filament::badge :color="$project->status->color()" class="w-fit">{{ $project->status->label() }}</x-filament::badge></dd>
                        <dt class="text-gray-500 dark:text-gray-400">Status</dt>
                        <dd class="col-span-2"><x-filament::badge :color="$workStatus->color()" class="w-fit">{{ $workStatus->label() }}</x-filament::badge></dd>
                    </dl>
                @else
                    <p class="text-sm text-gray-500 dark:text-gray-400">Choose a project to see it here and attach its documents.</p>
                @endif
            </x-filament::section>
        </div>
    </div>

    <div class="flex flex-wrap justify-end gap-3">
        {{ $this->cancelAction }}
        {{ $this->saveDraftAction }}
        {{ $this->sendAction }}
    </div>
</x-filament-panels::page>
