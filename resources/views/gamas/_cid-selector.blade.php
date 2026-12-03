@php
    $listMaxHeight = $listMaxHeight ?? 'max-h-[120px]';
    $cidsExpression = $cidsExpression ?? null;
@endphp

<div x-data="{
    search: '',
    selectedCids: (@js(old('cid_ids', []))).map(Number),
    cids: @if($cidsExpression) {{ $cidsExpression }} @else @js($cids) @endif,
    get filteredCids() {
        const s = this.search.trim().toLowerCase();
        if (!s) return this.cids;
        return this.cids.filter(c =>
            (c.cid && c.cid.toLowerCase().includes(s)) ||
            (c.customer_name && c.customer_name.toLowerCase().includes(s)) ||
            (c.cid_is && c.cid_is.toLowerCase().includes(s)) ||
            (c.vendor_name && c.vendor_name.toLowerCase().includes(s)) ||
            (c.service && c.service.toLowerCase().includes(s))
        );
    },
    get selectedCidItems() {
        return this.selectedCids
            .map(id => this.cids.find(c => Number(c.id) === id))
            .filter(Boolean);
    },
    toggleCid(id) {
        const numericId = Number(id);
        const idx = this.selectedCids.indexOf(numericId);
        if (idx === -1) {
            this.selectedCids.push(numericId);
        } else {
            this.selectedCids.splice(idx, 1);
        }
    },
    selectAll(filtered) {
        filtered.forEach(c => {
            const numericId = Number(c.id);
            if (!this.selectedCids.includes(numericId)) {
                this.selectedCids.push(numericId);
            }
        });
    },
    deselectAll() {
        this.selectedCids = [];
    }
}" class="mt-3 space-y-3">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <x-text-input type="text" x-model="search" :placeholder="__('modals.search_affected_cid')" class="flex-1" autocomplete="off" />
        <div class="flex gap-2">
            <button type="button" @click="selectAll(filteredCids)" class="rounded-lg border border-white/5 bg-[#262626] px-3 py-1.5 text-[11px] text-neutral-400 hover:bg-[#2f2f2f] hover:text-white">{{ __('modals.select_all') }}</button>
            <button type="button" @click="deselectAll()" class="rounded-lg border border-white/5 bg-[#262626] px-3 py-1.5 text-[11px] text-neutral-400 hover:bg-[#2f2f2f] hover:text-white">{{ __('modals.clear_all') }}</button>
        </div>
    </div>

    <p class="text-xs text-neutral-500" x-text="@js(__('modals.cid_selected', ['count' => ':count'])).replace(':count', selectedCids.length)"></p>

    {{-- Hidden inputs rendered from selectedCids so filtered-out selections are always submitted --}}
    <template x-for="id in selectedCids" :key="'selected-cid-' + id">
        <input type="hidden" name="cid_ids[]" :value="id">
    </template>

    <div x-show="selectedCidItems.length > 0" class="flex max-h-20 flex-wrap gap-1.5 overflow-y-auto rounded-lg border border-white/5 bg-[#181818] p-2">
        <template x-for="item in selectedCidItems" :key="'chip-' + item.id">
            <span class="inline-flex items-center gap-1 rounded-md border border-[#e66a4a]/30 bg-[#e66a4a]/10 px-2 py-0.5 text-[11px] text-[#ff8e70]">
                <span class="max-w-[180px] truncate" x-text="(item.customer_name || item.cid) + ' (' + item.cid + ')'"></span>
                <button type="button" @click="toggleCid(item.id)" class="ml-0.5 text-[#ff8e70]/70 hover:text-white" aria-label="Remove CID">&times;</button>
            </span>
        </template>
    </div>

    <div class="{{ $listMaxHeight }} overflow-auto rounded-lg border border-white/5">
        <template x-for="cid in filteredCids" :key="cid.id">
            <label class="flex cursor-pointer items-center gap-3 border-b border-white/5 px-4 py-3 transition hover:bg-white/[0.03]">
                <input type="checkbox" :value="cid.id"
                    :checked="selectedCids.includes(Number(cid.id))"
                    @change="toggleCid(cid.id)"
                    class="h-4 w-4 rounded border-neutral-600 bg-neutral-800 text-orange-500 focus:ring-orange-500/30">
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-white" x-text="cid.cid"></p>
                    <p class="text-xs text-neutral-500" x-text="(cid.customer_name || '-') + (cid.service ? ' — ' + cid.service : '')"></p>
                </div>
                <span class="text-[11px] text-neutral-500 shrink-0" x-text="cid.vendor_name || '-'"></span>
            </label>
        </template>
        <p x-show="filteredCids.length === 0" class="px-4 py-8 text-center text-sm text-neutral-500">{{ __('modals.no_cid_found') }}</p>
    </div>
</div>
