@php
    $record = $this->record ?? null;
    $shouldPoll = ($this->scriptWhisperPending ?? false)
        || ($record && \App\Models\WhisperJob::query()
            ->where('audio_id', $record->id)
            ->whereIn('status', ['pending', 'processing'])
            ->exists());
@endphp

@if($shouldPoll)
    <div wire:poll.5s="checkTranscriptionStatus"></div>
@endif
