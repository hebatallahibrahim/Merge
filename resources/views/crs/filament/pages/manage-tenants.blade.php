<x-filament-panels::page>
<style>
.tgrid{display:grid;grid-template-columns:repeat(4,1fr);gap:20px;padding:20px 0}
.tcard{position:relative;background:var(--fi-color-white,#fff);border-radius:.75rem;padding:1.2rem;display:flex;flex-direction:column;align-items:center;gap:10px;cursor:pointer;transition:all .15s;box-shadow:0 1px 2px 0 rgba(0,0,0,.05);ring:1px solid rgba(9,9,11,.05);border:1px solid rgba(9,9,11,.05)}
.tcard:hover{background:#f9fafb;box-shadow:0 4px 12px rgba(0,0,0,.1);transform:translateY(-1px)}
.tcard.tactive{background:#eff6ff;box-shadow:0 0 0 1.5px #378add}
.tcard-add,.tcard-settings{background:#fff;border:1.5px dashed #d1d5db;box-shadow:none;text-decoration:none}
.tcard-add:hover,.tcard-settings:hover{background:#f9fafb;border-color:#378add;transform:translateY(-1px)}
.tlogo{width:90px;height:90px;border-radius:18px;background:linear-gradient(135deg,#0c447c,#378add);display:flex;align-items:center;justify-content:center;overflow:hidden}
.tlogo img{width:100%;height:100%;object-fit:contain;padding:5px}
.tlogo svg{width:28px;height:28px;stroke:#fff}
.tlogo-add,.tlogo-settings{width:64px;height:64px;border-radius:14px;background:#f3f4f6;display:flex;align-items:center;justify-content:center}
.tlogo-add svg,.tlogo-settings svg{width:26px;height:26px;stroke:#9ca3af}
.tbadge{position:absolute;top:10px;right:10px;background:#378add;color:#fff;font-size:10px;font-weight:700;padding:2px 8px;border-radius:20px}
.tname{font-size:13px;font-weight:600;color:#111827;text-align:center}
.tsel{font-size:11px;color:#378add;font-weight:600;background:none;border:none;cursor:pointer;padding:2px 0}
.tadd-text,.tset-text{font-size:12px;color:#9ca3af;font-weight:500;text-align:center}
</style>
<div class="w-full py-4">
    <div class="tgrid">
        @php
        $logoMap = [
            'baitulmaal' => asset('crs-assets/logos/baitulmaal_logo.jfif'),
            'aidcouncil' => asset('crs-assets/logos/aidcouncil.png'),
        ];
        @endphp
        @foreach($tenants as $tenant)
        @php
            $isActive = $selectedTenantId === $tenant->id;
            $logo = $tenant->logo ? asset('storage/' . $tenant->logo) : ($logoMap[$tenant->id] ?? null);
        @endphp
        <div class="tcard {{ $isActive ? 'tactive' : '' }}" wire:click="selectTenant('{{ $tenant->id }}')">
            @if($isActive)<span class="tbadge">Active</span>@endif
            <div class="tlogo" style="{{ $logo ? 'background:#fff;box-shadow:0 0 0 1px #e5e7eb' : '' }}">
                @if($logo)
                    <img src="{{ $logo }}" alt="{{ $tenant->name }}">
                @else
                    <svg fill="none" viewBox="0 0 24 24"><path stroke="white" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                @endif
            </div>
            <div class="tname">{{ $tenant->name }}</div>
            @if(!$isActive)
                <button type="button" wire:click="selectTenant('{{ $tenant->id }}')" class="tsel">Select</button>
            @endif
        </div>
        @endforeach
        <a href="{{ url('admin/tenants/create') }}" class="tcard tcard-add">
            <div class="tlogo-add"><svg fill="none" viewBox="0 0 24 24"><path stroke="#9ca3af" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg></div>
            <div class="tadd-text">Add New</div>
        </a>
        <a href="{{ url('admin/user-management') }}" class="tcard tcard-settings">
            <div class="tlogo-settings"><svg fill="none" viewBox="0 0 24 24"><path stroke="#9ca3af" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><circle cx="12" cy="12" r="3" stroke="#9ca3af" stroke-width="2"/></svg></div>
            <div class="tset-text">Settings</div>
        </a>
    </div>
</div>
</x-filament-panels::page>
