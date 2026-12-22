@if ($url = $getRecord()?->streetViewEmbedUrl())
    {{-- Google's own viewer. It needs the referrer: the key only works from this site. --}}
    <iframe src="{{ $url }}" title="Street View of camera #{{ $getRecord()->id }}" loading="lazy" allowfullscreen
        referrerpolicy="strict-origin-when-cross-origin" style="border:0;width:100%;height:min(70vh,640px);border-radius:.5rem"></iframe>
@endif
