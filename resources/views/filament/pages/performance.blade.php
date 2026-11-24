<x-filament-panels::page>
    {{ $this->form }}

    @php
        $kpis = $this->kpis();
        $figures = $kpis->figures();
        $queues = $kpis->queues();
    @endphp

    <x-filament::section heading="KPIs" description="Each figure says what it is worked out from.">
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:12px;">
            @foreach ($figures as $figure)
                <div style="border:1px solid rgba(0,0,0,.08);border-radius:10px;padding:12px;" data-kpi="{{ $figure['key'] }}">
                    <div style="font-size:.8rem;opacity:.7;">{{ $figure['label'] }}</div>
                    <div style="font-size:1.5rem;font-weight:600;margin:4px 0;">{{ $figure['value'] }}</div>
                    <div style="font-size:.75rem;opacity:.7;">{{ $figure['basis'] }}</div>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section heading="Action queues" description="Wells someone has to deal with now.">
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:12px;">
            @foreach ($queues as $name => $projects)
                <div style="border:1px solid rgba(0,0,0,.08);border-radius:10px;padding:12px;">
                    <div style="display:flex;justify-content:space-between;font-weight:600;">
                        <span>{{ $name }}</span><span>{{ $projects->count() }}</span>
                    </div>
                    <ul style="margin-top:6px;font-size:.85rem;">
                        @forelse ($projects->take(8) as $project)
                            <li>
                                <a href="{{ \App\Filament\Resources\Projects\ProjectResource::getUrl('view', ['record' => $project]) }}" style="text-decoration:underline;">{{ $project->project_id }}</a>
                                <span style="opacity:.7;">· {{ $project->status->label() }}{{ $project->projectOwner ? ' · '.$project->projectOwner->name : '' }}</span>
                            </li>
                        @empty
                            <li style="opacity:.6;">None</li>
                        @endforelse
                        @if ($projects->count() > 8)
                            <li style="opacity:.6;">and {{ $projects->count() - 8 }} more</li>
                        @endif
                    </ul>
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-panels::page>
