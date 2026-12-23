@if ($changes->isEmpty())
    <p>No changes have been made to this camera here.</p>
@else
    <table style="width: 100%; border-collapse: collapse; font-size: 0.875rem;">
        <thead>
            <tr style="text-align: left; border-bottom: 1px solid #ccc;">
                <th style="padding: 0.4rem;">When</th>
                <th style="padding: 0.4rem;">Who</th>
                <th style="padding: 0.4rem;">Changed</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($changes as $change)
                <tr style="border-bottom: 1px solid #eee; vertical-align: top;">
                    <td style="padding: 0.4rem; white-space: nowrap;">{{ $change->created_at?->format('j M Y H:i') }}</td>
                    <td style="padding: 0.4rem;">
                        {{ $change->user?->name ?? 'Community map or deleted user' }}
                        @if ($change->submission_id)
                            <br><span style="opacity: 0.7;">submission #{{ $change->submission_id }}</span>
                        @endif
                    </td>
                    <td style="padding: 0.4rem;">
                        @if ($change->before === null)
                            Camera added
                        @else
                            @foreach ($change->after as $field => $value)
                                @if (($change->before[$field] ?? null) != $value)
                                    {{ $field }}: {{ $change->before[$field] ?? '—' }} → {{ $value ?? '—' }}<br>
                                @endif
                            @endforeach
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
