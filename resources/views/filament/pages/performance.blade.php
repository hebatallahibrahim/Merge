<x-filament-panels::page>
    {{ $this->form }}

    @php
        $kpis = $this->kpis();
        $figures = $kpis->figures();
        $queues = $kpis->queues();
        $stageColours = \App\Domain\Report\Support\ProjectKpis::stageColours();

        $icons = [
            'total' => ['heroicon-o-rectangle-stack', 'blue'], 'completed' => ['heroicon-o-check-badge', 'green'],
            'on_time' => ['heroicon-o-clock', 'green'], 'cycle' => ['heroicon-o-arrow-path', 'amber'],
            'overdue' => ['heroicon-o-exclamation-triangle', 'red'], 'on_hold' => ['heroicon-o-pause-circle', 'red'],
            'cost_variance' => ['heroicon-o-scale', 'gold'], 'reporting' => ['heroicon-o-document-check', 'violet'],
            'operational' => ['heroicon-o-bolt', 'blue'], 'by_stage' => ['heroicon-o-queue-list', 'gold'],
        ];

        // Each queue's colour and what it asks of someone.
        $queueMeta = [
            'Overdue' => ['#ef4444', 'Past the stage target or the next action date'],
            'On Hold' => ['#f87171', 'A blocker on the issues register'],
            'Pending approval' => ['#818cf8', 'Handed in, waiting for a signature'],
            'Missing evidence' => ['#f59e0b', 'A stage in progress without its deliverables'],
            'Completed, not closed' => ['#10b981', 'Inaugurated; closing is what remains'],
            'Reports due' => ['#8b5cf6', 'A donor report late or due within a week'],
        ];
        $queueMax = max(1, collect($queues)->map->count()->max());
    @endphp

    <x-filament::section heading="KPIs" description="Each figure says what it is worked out from, and the chart shows what lies behind it.">
        <div class="wms-perf__grid">
            @foreach ($figures as $figure)
                @php [$icon, $tone] = $icons[$figure['key']] ?? ['heroicon-o-chart-bar', 'blue']; @endphp
                <div class="wms-kpi" data-kpi="{{ $figure['key'] }}">
                    <div class="wms-kpi__head">
                        <span class="wms-kpi__icon wms-kpi__icon--{{ $tone }}"><x-filament::icon :icon="$icon" /></span>
                        <span class="wms-kpi__label">{{ $figure['label'] }}</span>
                    </div>
                    <div class="wms-kpi__value">{{ $figure['value'] }}</div>
                    <p class="wms-kpi__desc">{{ $figure['basis'] }}</p>
                    @isset($figure['chart'])
                        <div class="wms-kpi__chart">
                            @include('filament.partials.kpi-chart', ['chart' => $figure['chart']])
                        </div>
                    @endisset
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section heading="Action queues" description="Wells someone has to deal with now.">
        {{-- Where the pressure is, at a glance. --}}
        <div class="wms-queues__summary" role="list">
            @foreach ($queues as $name => $projects)
                @php [$colour] = $queueMeta[$name] ?? ['#9ca3af']; @endphp
                <a href="#queue-{{ \Illuminate\Support\Str::slug($name) }}" class="wms-queues__tile" role="listitem">
                    <span class="wms-queues__tile-name">{{ $name }}</span>
                    <span class="wms-queues__tile-count" style="color: {{ $projects->isEmpty() ? '#9ca3af' : $colour }}">{{ $projects->count() }}</span>
                    <span class="wms-queues__tile-track"><span style="width: {{ $projects->count() / $queueMax * 100 }}%; background: {{ $colour }}"></span></span>
                </a>
            @endforeach
        </div>

        <div class="wms-queues__grid">
            @foreach ($queues as $name => $projects)
                @php [$colour, $hint] = $queueMeta[$name] ?? ['#9ca3af', '']; @endphp
                <div class="wms-queue" id="queue-{{ \Illuminate\Support\Str::slug($name) }}" style="--queue: {{ $colour }}">
                    <div class="wms-queue__head">
                        <span>{{ $name }}</span>
                        <span class="wms-queue__count">{{ $projects->count() }}</span>
                    </div>
                    <p class="wms-queue__hint">{{ $hint }}</p>

                    {{-- Who holds the late and stuck wells. --}}
                    @if (in_array($name, ['Overdue', 'On Hold'], true) && $projects->isNotEmpty())
                        @php
                            $owners = $projects->countBy(fn ($p) => $p->projectOwner?->name ?? 'No owner')->sortDesc();
                            $ownerMax = max(1, $owners->max());
                        @endphp
                        <ul class="wms-perf__bars wms-queue__owners" aria-label="By owner">
                            @foreach ($owners->take(4) as $owner => $n)
                                <li>
                                    <span class="wms-perf__bars-label">{{ $owner }}</span>
                                    <span class="wms-perf__bars-track"><span style="width: {{ $n / $ownerMax * 100 }}%; background: {{ $colour }}"></span></span>
                                    <b>{{ $n }}</b>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <ul class="wms-queue__list">
                        @forelse ($projects->take(8) as $project)
                            @php $stage = $project->status::getMorphClass(); @endphp
                            <li>
                                <a href="{{ \App\Filament\Resources\Projects\ProjectResource::getUrl('view', ['record' => $project]) }}">{{ $project->project_id }}</a>
                                <span class="wms-queue__stage"><i style="background: {{ $stageColours[$stage] ?? '#a8a29e' }}"></i>{{ $project->status->label() }}</span>
                                @if ($name === 'Overdue' && ($late = \App\Domain\Report\Support\ProjectKpis::daysLate($project)) !== null)
                                    <span class="wms-queue__late">{{ $late }} {{ $late === 1 ? 'day' : 'days' }} late</span>
                                @endif
                                @if ($project->projectOwner)
                                    <span class="wms-queue__owner">{{ $project->projectOwner->name }}</span>
                                @endif
                            </li>
                        @empty
                            <li class="wms-queue__empty">None</li>
                        @endforelse
                        @if ($projects->count() > 8)
                            <li class="wms-queue__more">and {{ $projects->count() - 8 }} more</li>
                        @endif
                    </ul>
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-panels::page>
