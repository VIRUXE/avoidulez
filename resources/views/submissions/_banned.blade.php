@if (auth()->user()->isBanned())
    <div class="govuk-warning-text">
        <span class="govuk-warning-text__icon" aria-hidden="true">!</span>
        <strong class="govuk-warning-text__text">
            <span class="govuk-visually-hidden">Warning</span>
            Your account has been stopped from sending camera reports.
        </strong>
    </div>
@endif
