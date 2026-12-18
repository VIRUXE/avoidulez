@foreach ($submissions as $s)
    <p>{{ $s->note }} {{ $s->state }} {{ $s->review_note }}</p>
@endforeach
