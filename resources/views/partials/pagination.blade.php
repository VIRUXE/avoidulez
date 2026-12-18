@if ($paginator->hasPages())
    <nav class="govuk-pagination" aria-label="Pagination">
        @if (! $paginator->onFirstPage())
            <div class="govuk-pagination__prev">
                <a class="govuk-link govuk-pagination__link" href="{{ $paginator->previousPageUrl() }}" rel="prev"><span class="govuk-pagination__link-title">Previous<span class="govuk-visually-hidden"> page</span></span></a>
            </div>
        @endif
        @if ($paginator->hasMorePages())
            <div class="govuk-pagination__next">
                <a class="govuk-link govuk-pagination__link" href="{{ $paginator->nextPageUrl() }}" rel="next"><span class="govuk-pagination__link-title">Next<span class="govuk-visually-hidden"> page</span></span></a>
            </div>
        @endif
    </nav>
@endif
