@if ($rows->hasPages())
    <div class="pn-row">
        <x-filament::button color="gray" :disabled="$rows->onFirstPage()" wire:click="previousPage">Previous</x-filament::button>
        <span>Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }}</span>
        <x-filament::button color="gray" :disabled="!$rows->hasMorePages()" wire:click="nextPage">Next</x-filament::button>
    </div>
@endif
