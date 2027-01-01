<nav aria-label="Pagination" class="flex flex-wrap items-center justify-between gap-3" x-show="pageCount > 1">
    <p class="text-xs text-ink-600" aria-live="polite" x-text="pageSummary"></p>
    <div class="flex items-center gap-2">
        <button type="button" class="page-control" x-bind:disabled="currentPage === 1" @click="page = currentPage - 1">Previous</button>
        <span class="px-1 text-xs text-ink-600 tabular-nums" x-text="`${currentPage} / ${pageCount}`"></span>
        <button type="button" class="page-control" x-bind:disabled="currentPage === pageCount" @click="page = currentPage + 1">Next</button>
    </div>
</nav>
