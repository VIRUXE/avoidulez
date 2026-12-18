@php($flashError = session('error'))
@if ($errors->any() || $flashError)
    <div class="govuk-error-summary" data-module="govuk-error-summary">
        <div role="alert">
            <h2 class="govuk-error-summary__title">There is a problem</h2>
            <div class="govuk-error-summary__body">
                <ul class="govuk-list govuk-error-summary__list">
                    @if ($flashError)
                        <li>{{ $flashError }}</li>
                    @endif
                    @foreach ($errors->keys() as $field)
                        <li><a href="#{{ $field }}">{{ $errors->first($field) }}</a></li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
@endif
