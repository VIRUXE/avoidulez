@php
    $camera = $submission->camera;
    $proposed = $submission->proposed ?? [];
    $lat = $proposed['lat'] ?? $camera?->lat;
    $lng = $proposed['lng'] ?? $camera?->lng;
    $moved = $camera && (isset($proposed['lat']) || isset($proposed['lng']));
    $pad = 0.0025;
@endphp

@if ($lat !== null && $lng !== null)
    <iframe
        title="Map of the reported position"
        style="width: 100%; height: 360px; border: 1px solid #ccc;"
        loading="lazy"
        referrerpolicy="no-referrer"
        src="https://www.openstreetmap.org/export/embed.html?bbox={{ $lng - $pad }}%2C{{ $lat - $pad }}%2C{{ $lng + $pad }}%2C{{ $lat + $pad }}&amp;layer=mapnik&amp;marker={{ $lat }}%2C{{ $lng }}"></iframe>
    <p style="margin-top: 0.5rem;">
        {{ $moved ? 'Proposed position' : 'Position' }}: {{ $lat }}, {{ $lng }}
        @if ($moved)
            <br>Current position: {{ $camera->lat }}, {{ $camera->lng }}
        @endif
        <br>
        <a href="https://www.google.com/maps?q={{ $lat }},{{ $lng }}&amp;layer=c&amp;cbll={{ $lat }},{{ $lng }}" target="_blank" rel="noopener" style="text-decoration: underline;">Open in Google Maps and Street View</a>
    </p>
@else
    <p>This submission has no position.</p>
@endif
