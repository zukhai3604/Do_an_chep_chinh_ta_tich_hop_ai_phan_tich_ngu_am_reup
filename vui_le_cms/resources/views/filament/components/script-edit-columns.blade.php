@php
    $scriptContent = $getState();
    $audio = isset($record) ? $record : (isset($component) ? $component->getRecord() : null);
    $aiScanRunning = $aiScanRunning ?? false;
    $scriptWhisperPending = $scriptWhisperPending ?? false;

    $validationResult = null;
    $alignedTokens = [];

    $workingSnapshotId = session('audio_working_snap_' . ($audio?->id ?? '')) ?? $audio?->current_snapshot_id;
    $workingSnapshot = $audio
        ? app(\App\Services\Audio\ScriptSnapshotService::class)->resolveWorkingSnapshot($audio, $workingSnapshotId)
        : null;
    $existingCloze = $workingSnapshot?->clozeExercises()->first();
    $isClozeOutOfSync = $existingCloze?->isOutOfSyncWithSnapshot() ?? false;
    $clozeDesignUrl = ($audio && $workingSnapshot)
        ? \App\Filament\Resources\AudioResource::getUrl('cloze', ['record' => $audio->id]) . '?snapshot=' . $workingSnapshot->id
        : null;

    if (empty(trim((string) $scriptContent))) {
        $validationResult = [
            'status' => 'empty',
            'message' => 'Chưa có lời thoại. Hãy nhập chữ bên trái.',
        ];
    } else {
        try {
            $validator = app(\App\Services\Audio\WhisperValidationService::class);
            $validationResult = $validator->previewFromCache($audio, $scriptContent, $workingSnapshot?->id);

            if (($validationResult['status'] ?? null) === 'success') {
                $alignedTokens = $validationResult['aligned_tokens'] ?? [];
            }
        } catch (\Exception $e) {
            $validationResult = [
                'status' => 'error',
                'message' => 'Lỗi kiểm định AI: ' . $e->getMessage(),
            ];
        }
    }
@endphp

@if($existingCloze)
    @include('filament.components.partials.cloze-stale-warning', [
        'clozeUrl' => $clozeDesignUrl,
        'compact' => true,
    ])
@endif

<div
    class="cms-script-edit-pair"
    style="display: flex; flex-direction: row; flex-wrap: nowrap; align-items: flex-start; gap: 1.25rem; width: 100%; max-width: 100%; box-sizing: border-box;"
>
    <div class="cms-script-edit-pair__col" style="flex: 1 1 0; min-width: 0; width: 50%; max-width: 50%; display: flex; flex-direction: column; gap: 0.5rem; box-sizing: border-box;">
        <label for="script_editor_textarea" class="cms-script-edit-pair__label">
            Lời thoại<sup class="cms-script-edit-pair__required">*</sup>
        </label>
        <div class="cms-script-panel-box cms-script-panel-box--editor" style="width: 100%; height: 440px; min-height: 440px; max-height: 440px; box-sizing: border-box; overflow: hidden;">
            <textarea
                id="script_editor_textarea"
                class="cms-script-editor cms-script-panel-scroll"
                style="width: 100%; height: 100%; box-sizing: border-box; display: block; resize: none; overflow-y: auto;"
                {{ $applyStateBindingModifiers('wire:model') }}="{{ $getStatePath() }}"
                placeholder="Nhập hoặc dán nội dung kịch bản tiếng Anh tại đây..."
                required
            >{{ $scriptContent }}</textarea>
        </div>
    </div>

    <div class="cms-script-edit-pair__col" style="flex: 1 1 0; min-width: 0; width: 50%; max-width: 50%; display: flex; flex-direction: column; gap: 0.5rem; box-sizing: border-box;">
        <div class="cms-script-edit-pair__label">{{ \App\Filament\Support\CmsContentLabels::XEM_TRUOC_LOI }}</div>
        @include('filament.components.partials.script-validation-canvas', [
            'validationResult' => $validationResult,
            'alignedTokens' => $alignedTokens,
            'aiScanRunning' => $aiScanRunning || $scriptWhisperPending,
        ])
    </div>
</div>

<script>
    (function () {
        var checkInterval = setInterval(function () {
            var textarea = document.getElementById('script_editor_textarea');
            var canvas = document.getElementById('validation_canvas_container');

            if (!textarea || !canvas) {
                return;
            }

            clearInterval(checkInterval);

            var isSyncingTextarea = false;
            var isSyncingCanvas = false;

            textarea.addEventListener('scroll', function () {
                if (!isSyncingCanvas) {
                    isSyncingTextarea = true;
                    canvas.scrollTop = textarea.scrollTop;
                    setTimeout(function () { isSyncingTextarea = false; }, 50);
                }
            });

            canvas.scrollTop = textarea.scrollTop;

            canvas.addEventListener('scroll', function () {
                if (!isSyncingTextarea) {
                    isSyncingCanvas = true;
                    textarea.scrollTop = canvas.scrollTop;
                    setTimeout(function () { isSyncingCanvas = false; }, 50);
                }
            });
        }, 300);
    })();
</script>
