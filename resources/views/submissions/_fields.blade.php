{{-- Shared by the new-camera and update forms. $camera is null for a new camera. --}}
@php
    $statuses = [
        'live' => ['Working', 'The camera is in place and looks like it works.'],
        'obscured' => ['Covered', 'Painted, stickered or covered, but still there.'],
        'destroyed' => ['Destroyed', 'Cut down, burnt, or the camera is missing from the pole.'],
    ];
    if ($camera) {
        $statuses['removed'] = ['Removed', 'There is no camera or pole here any more.'];
    }
    $status = old('status', $camera?->status->value);
@endphp

<div class="govuk-form-group @error('lat') govuk-form-group--error @enderror @error('lng') govuk-form-group--error @enderror">
    <fieldset class="govuk-fieldset">
        <legend class="govuk-fieldset__legend govuk-fieldset__legend--m">Where is it?</legend>
        <div class="govuk-hint">Make the map bigger with the + button, then press the spot where the camera is.</div>
        @error('lat')<p class="govuk-error-message"><span class="govuk-visually-hidden">Error:</span> {{ $message }}</p>@enderror
        @error('lng')<p class="govuk-error-message"><span class="govuk-visually-hidden">Error:</span> {{ $message }}</p>@enderror
        <div class="app-map app-map--picker" data-map-picker data-lat-input="lat" data-lng-input="lng"></div>
        <p class="govuk-hint">These two boxes fill themselves in when you press the map. You do not need to type in them.</p>
        <div class="app-coordinates">
            <div class="govuk-form-group">
                <label class="govuk-label" for="lat">Latitude</label>
                <input class="govuk-input govuk-input--width-10 @error('lat') govuk-input--error @enderror" id="lat" name="lat" type="text" inputmode="decimal" value="{{ old('lat', $camera?->lat) }}">
            </div>
            <div class="govuk-form-group">
                <label class="govuk-label" for="lng">Longitude</label>
                <input class="govuk-input govuk-input--width-10 @error('lng') govuk-input--error @enderror" id="lng" name="lng" type="text" inputmode="decimal" value="{{ old('lng', $camera?->lng) }}">
            </div>
        </div>
    </fieldset>
</div>

<div class="govuk-form-group @error('status') govuk-form-group--error @enderror">
    <fieldset class="govuk-fieldset">
        <legend class="govuk-fieldset__legend govuk-fieldset__legend--m">What state is it in?</legend>
        @error('status')<p class="govuk-error-message"><span class="govuk-visually-hidden">Error:</span> {{ $message }}</p>@enderror
        <div class="govuk-radios" data-module="govuk-radios">
            @foreach ($statuses as $value => [$label, $hint])
                <div class="govuk-radios__item">
                    <input class="govuk-radios__input" id="{{ $loop->first ? 'status' : 'status-'.$value }}" name="status" type="radio" value="{{ $value }}" @checked($status === $value) aria-describedby="status-{{ $value }}-hint">
                    <label class="govuk-label govuk-radios__label" for="{{ $loop->first ? 'status' : 'status-'.$value }}">{{ $label }}</label>
                    <div id="status-{{ $value }}-hint" class="govuk-hint govuk-radios__hint">{{ $hint }}</div>
                </div>
            @endforeach
        </div>
    </fieldset>
</div>

<div class="govuk-form-group @error('mount') govuk-form-group--error @enderror">
    <label class="govuk-label govuk-label--m" for="mount">What is it mounted on? (optional)</label>
    @error('mount')<p class="govuk-error-message"><span class="govuk-visually-hidden">Error:</span> {{ $message }}</p>@enderror
    <select class="govuk-select" id="mount" name="mount">
        <option value="">Not sure</option>
        @foreach (['traf' => 'Traffic lights', 'pole' => 'Its own pole', 'high' => 'High up, on a gantry or tall mast', 'other' => 'Something else'] as $value => $label)
            <option value="{{ $value }}" @selected(old('mount', $camera?->mount) === $value)>{{ $label }}</option>
        @endforeach
    </select>
</div>

<div class="govuk-form-group @error('bearing') govuk-form-group--error @enderror">
    <label class="govuk-label govuk-label--m" for="bearing">Which way does it face? (optional)</label>
    <div class="govuk-hint" id="bearing-hint">Leave this empty if you do not know. If you do, give the compass direction as a number: north is 0, east is 90, south is 180, west is 270.</div>
    @error('bearing')<p class="govuk-error-message"><span class="govuk-visually-hidden">Error:</span> {{ $message }}</p>@enderror
    <input class="govuk-input govuk-input--width-4 @error('bearing') govuk-input--error @enderror" id="bearing" name="bearing" type="text" inputmode="numeric" value="{{ old('bearing', $camera?->bearing) }}" aria-describedby="bearing-hint">
</div>

<div class="govuk-form-group govuk-character-count @error('note') govuk-form-group--error @enderror" data-module="govuk-character-count" data-maxlength="{{ \App\Models\CameraSubmission::NOTE_MAX }}">
    <label class="govuk-label govuk-label--m" for="note">Anything that helps us check it? (optional)</label>
    <div class="govuk-hint" id="note-hint">For example which junction, which side of the road, and when you saw it.</div>
    @error('note')<p class="govuk-error-message"><span class="govuk-visually-hidden">Error:</span> {{ $message }}</p>@enderror
    <textarea class="govuk-textarea govuk-js-character-count @error('note') govuk-textarea--error @enderror" id="note" name="note" rows="4" aria-describedby="note-hint note-info">{{ old('note') }}</textarea>
    <div id="note-info" class="govuk-hint govuk-character-count__message">You can enter up to {{ number_format(\App\Models\CameraSubmission::NOTE_MAX) }} characters</div>
</div>
