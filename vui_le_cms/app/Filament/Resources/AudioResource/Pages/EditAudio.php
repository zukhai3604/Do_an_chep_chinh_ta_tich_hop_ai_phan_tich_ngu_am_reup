<?php

namespace App\Filament\Resources\AudioResource\Pages;

use App\Filament\Concerns\InteractsWithAudioStatsDetails;
use App\Filament\Concerns\InteractsWithAudioScriptAiScan;
use App\Filament\Concerns\InteractsWithBlankStatsSort;
use App\Filament\Concerns\ModeratesAudioComments;
use App\Filament\Pages\CmsEditRecord;
use App\Filament\Resources\AudioResource;
use App\Services\Notification\NotificationService;
use App\Support\Notification\AppNotificationTypes;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Actions\ActionGroup;

use Livewire\WithFileUploads;

class EditAudio extends CmsEditRecord
{
    use WithFileUploads;
    use ModeratesAudioComments;
    use InteractsWithBlankStatsSort;
    use InteractsWithAudioStatsDetails;
    use InteractsWithAudioScriptAiScan;

    protected static string $resource = AudioResource::class;

    protected function getHeaderWidgets(): array
    {
        return [];
    }

    public ?string $workingSnapshotId = null;

    public $newAudioFile;

    public function saveNewAudio(): void
    {
        if (!auth()->user()?->can('update_audios')) {
            Notification::make()->title('Không có quyền')->body('Bạn chưa được cấp quyền quản lý bài nghe.')->danger()->send();
            return;
        }

        if (!$this->newAudioFile) {
            Notification::make()
                ->title('Vui lòng chọn một file âm thanh')
                ->warning()
                ->send();
            return;
        }

        try {
            $service = app(\App\Services\Media\CloudinaryMediaService::class);
            $oldId = $this->record->audio_public_id;

            $upload = $service->uploadAudioFile($this->newAudioFile->getRealPath(), $this->record->getKey());
            $service->purgeIfReplaced($oldId, $upload['public_id'], 'video');

            $audioPublicId = $service->ensureStandardPath(
                $upload['public_id'],
                \App\Support\Media\CloudinaryFolder::AudioFile,
                (string) $this->record->getKey(),
                'video'
            );

            $this->record->update([
                'audio_public_id' => $audioPublicId,
                'duration' => $upload['duration']
            ]);


            $workingSnap = $this->getWorkingSnapshot();
            if ($workingSnap) {
                $workingSnap->update(['is_verified' => false]);
            }


            $this->newAudioFile = null;


            $this->refreshAfterSnapshotMutation(refillForm: true);

            Notification::make()
                ->title('Cập nhật file Audio thành công! 🚀')
                ->success()
                ->send();
        } catch (\Exception $e) {
            Notification::make()
                ->title('Lỗi tải file')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }


    public function refreshAfterSnapshotMutation(bool $refillForm = false): void
    {
        $preserved = array_intersect_key($this->data ?? [], array_flip([
            'is_enabled',
            'status',
            'title',
            'description',
            'category_id',
            'difficulty_id',
            'audio_source_id',
            'uploader_note',
            'duration',
            'audio_public_id',
            'thumbnail_public_id',
            'audioTopics',
            'audioTags',
        ]));

        $this->record->refresh();

        if ($refillForm) {
            $this->fillForm();
            foreach ($preserved as $key => $value) {
                $this->data[$key] = $value;
            }
        }

        $this->dispatch('$refresh');
    }

    public function mount(int|string $record): void
    {
        parent::mount($record);


        $this->workingSnapshotId = session('audio_working_snap_' . $this->record->id)
            ?? $this->record->current_snapshot_id
            ?? $this->record->snapshots()->first()?->id;

        if ($this->workingSnapshotId) {
            session(['audio_working_snap_' . $this->record->id => $this->workingSnapshotId]);
        }
    }


    public function getWorkingSnapshot(): ?\App\Models\AudioSnapshot
    {
        if (!$this->workingSnapshotId)
            return null;
        return \App\Models\AudioSnapshot::find($this->workingSnapshotId);
    }


    public function setWorkingSnapshot(string $snapshotId): void
    {
        $snapshot = \App\Models\AudioSnapshot::findOrFail($snapshotId);


        $this->workingSnapshotId = $snapshot->id;


        session(['audio_working_snap_' . $this->record->id => $snapshot->id]);


        $this->refreshAfterSnapshotMutation(refillForm: true);

        Notification::make()
            ->title("Đã chuyển sang phiên bản v{$snapshot->version}")
            ->success()
            ->send();
    }

    public function getMaxContentWidth(): \Filament\Support\Enums\Width|string|null
    {
        return \Filament\Support\Enums\Width::Full;
    }

    public function hasCombinedRelationManagerTabsWithForm(): bool
    {
        return false;
    }

    public function getFooter(): ?\Illuminate\Contracts\View\View
    {
        return view('filament.components.whisper-poll');
    }

    public function getContentTabLabel(): ?string
    {
        return '📦 Thông tin & Kịch bản';
    }


    public ?string $activeWhisperJobId = null;


    public function checkTranscriptionStatus(): void
    {
        $this->refreshWhisperTranscriptionUi(true);
    }

    protected function getEditHeaderActions(): array
    {
        return [

            ActionGroup::make([
                Actions\Action::make('sync')
                    ->label(\App\Filament\Support\CmsContentLabels::TACH_DONG_LOI)
                    ->icon('heroicon-o-clock')
                    ->color('warning')
                    ->disabled(fn() => !$this->workingSnapshotId || !$this->getWorkingSnapshot()?->is_verified)
                    ->tooltip(function () {
                        if (!$this->workingSnapshotId) {
                            return 'Vui lòng chọn hoặc tạo phiên bản trước';
                        }
                        $snapshot = $this->getWorkingSnapshot();
                        if (!$snapshot?->is_verified) {
                            return 'Vui lòng sửa và lưu lời thoại trước khi đồng bộ!';
                        }
                        return 'Bước 2: Chia lời thành các đoạn hiển thị (sau khi đã lưu lời thoại)';
                    })
                    ->action(function () {
                        $snapshot = $this->getWorkingSnapshot();
                        return redirect(AudioResource::getUrl('sync', [
                            'record' => $this->record,
                            'snapshot' => $snapshot->id
                        ]));
                    }),

                Actions\Action::make('manage_cloze')
                    ->label(fn() => ($this->getWorkingSnapshot()?->clozeExercises()->exists()) ? 'Thiết kế bài chép chính tả' : 'Tạo bài chép chính tả')
                    ->icon('heroicon-o-puzzle-piece')
                    ->color('success')
                    ->disabled(fn() => !$this->workingSnapshotId || !$this->getWorkingSnapshot()?->is_verified)
                    ->tooltip(function () {
                        if (!$this->workingSnapshotId) {
                            return 'Vui lòng chọn hoặc tạo phiên bản trước khi thiết kế bài chép chính tả';
                        }
                        $snapshot = $this->getWorkingSnapshot();
                        if (!$snapshot?->is_verified) {
                            return 'Vui lòng sửa và lưu lời thoại trước!';
                        }
                        return 'Chọn các từ ẩn cho bài chép chính tả (mức dễ và khó)';
                    })
                    ->action(function () {
                        $snapshot = $this->getWorkingSnapshot();
                        return redirect(AudioResource::getUrl('cloze', [
                            'record' => $this->record,
                            'snapshot' => $snapshot->id
                        ]));
                    }),
            ])->label('Công cụ hỗ trợ')->icon('heroicon-m-wrench-screwdriver')->button(),


            ActionGroup::make([
                \App\Filament\Support\CmsActionConfirmations::approve(
                    Actions\Action::make('approve')
                        ->label('Phê duyệt bài nghe')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->visible(fn() => $this->record->status === 'pending'),
                    'bài nghe này',
                )->action(function () {
                    if (!$this->assertCanApproveWorkingSnapshot()) {
                        return;
                    }

                    $this->record->update(['status' => 'approved', 'approved_by' => auth()->id()]);
                    try {
                        app(NotificationService::class)->notifyUser($this->record->user_id, [
                            'title' => 'Bài nghe đã được phê duyệt',
                            'content' => sprintf(
                                'Bài "%s" của bạn đã được đăng lên hệ thống.',
                                $this->record->title,
                            ),
                            'type' => AppNotificationTypes::AUDIO_APPROVED,
                            'target_url' => "audio://{$this->record->id}",
                            'metadata' => [
                                'audio' => [
                                    'id' => $this->record->id,
                                    'title' => $this->record->title,
                                ],
                            ],
                        ]);
                    } catch (\Throwable) {

                    }
                    Notification::make()->title('Đã phê duyệt')->success()->send();
                }),

                \App\Filament\Support\CmsActionConfirmations::reject(
                    Actions\Action::make('reject')
                        ->label('Từ chối bài nghe')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->visible(fn() => $this->record->status === 'pending'),
                )
                    ->form([
                        \Filament\Forms\Components\Textarea::make('rejection_reason')->required()->label('Lý do từ chối'),
                    ])
                    ->action(function (array $data) {
                        $this->record->update(['status' => 'rejected', 'rejection_reason' => $data['rejection_reason']]);
                        try {
                            app(NotificationService::class)->notifyUser($this->record->user_id, [
                                'title' => 'Bài nghe bị từ chối',
                                'content' => sprintf(
                                    'Bài "%s" không được duyệt. Lý do: %s',
                                    $this->record->title,
                                    $data['rejection_reason'],
                                ),
                                'type' => AppNotificationTypes::AUDIO_REJECTED,
                                'metadata' => [
                                    'audio' => [
                                        'id' => $this->record->id,
                                        'title' => $this->record->title,
                                    ],
                                    'rejection_reason' => $data['rejection_reason'],
                                ],
                            ]);
                        } catch (\Throwable) {

                        }
                        Notification::make()->title('Đã từ chối')->danger()->send();
                    }),
            ])
                ->label('Trạng thái bài')
                ->icon('heroicon-m-shield-check')
                ->button()
                ->outlined()
                ->visible(fn() => $this->record->status === 'pending'
                    && $this->record->user !== null
                    && !$this->record->user->hasRole('admin')
                    && !$this->record->user->hasRole('mod')
                    && auth()->user()?->can('approve_audios')),

            Actions\DeleteAction::make()
                ->icon('heroicon-o-trash')
                ->visible(fn() => auth()->user()?->can('delete_audios') ?? false),
        ];
    }


    public function generateDraftFromScript(): void
    {
        $script = $this->record->currentScript;
        if (!$script || empty($script->content)) {
            Notification::make()->title('Lỗi')->body('Kịch bản trống, không thể tạo phiên bản.')->danger()->send();
            return;
        }

        $tokens = [];


        $sourceText = $script->content;
        $rawWords = preg_split('/(\s+)/u', $sourceText, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $wordCounter = 0;
        foreach ($rawWords as $rawWord) {
            if (trim($rawWord) === '' && !str_contains($rawWord, "\n"))
                continue;
            if (str_contains($rawWord, "\n")) {
                for ($i = 0; $i < substr_count($rawWord, "\n"); $i++) {
                    $tokens[] = ['id' => "nl_" . $wordCounter++, 'o' => "\n", 't' => "\n"];
                }
                continue;
            }
            $tokens[] = ['id' => "w_" . $wordCounter++, 'o' => $rawWord, 't' => \App\Models\Audio::hardenNormalize($rawWord)];
        }

        $draft = app(\App\Services\Audio\SnapshotPublisher::class)->generateDraft(
            $this->record,
            $sourceText,
            $tokens
        );

        $this->workingSnapshotId = $draft->id;
        session(['audio_working_snap_' . $this->record->id => $draft->id]);

        $this->refreshAfterSnapshotMutation();

        Notification::make()->title("Đã tạo bản nháp v{$draft->version}")->body("Tự động chuyển bối cảnh làm việc sang v{$draft->version}")->success()->send();
    }


    public function duplicateToDraft(string $snapshotId): void
    {
        $source = \App\Models\AudioSnapshot::findOrFail($snapshotId);
        $draft = app(\App\Services\Audio\SnapshotCloner::class)->cloneToDraft($source);

        $this->workingSnapshotId = $draft->id;
        session(['audio_working_snap_' . $this->record->id => $draft->id]);

        $this->refreshAfterSnapshotMutation();

        Notification::make()->title("Đã nhân bản thành bản nháp v{$draft->version}")->body("Tự động chuyển bối cảnh làm việc sang v{$draft->version}")->success()->send();
    }


    public function stageDraftForPublish(string $snapshotId): void
    {
        $snapshot = \App\Models\AudioSnapshot::findOrFail($snapshotId);

        if (!$this->assertSnapshotPublishable($snapshot)) {
            return;
        }

        \App\Models\AudioSnapshot::where('audio_id', $this->record->id)
            ->where('id', '!=', $snapshot->id)
            ->where('status', 'pending_publish')
            ->update(['status' => 'draft']);

        app(\App\Services\Audio\SnapshotPublisher::class)->stageToPendingPublish($snapshot);

        $this->refreshAfterSnapshotMutation();

        Notification::make()
            ->title("✅ Phiên bản v{$snapshot->version} đang chờ phát hành")
            ->body('Kiểm tra lại form (điểm, hiển thị app, …) rồi bấm **Lưu thay đổi** để phát hành lên app.')
            ->warning()
            ->send();
    }

    protected function assertSnapshotPublishable(\App\Models\AudioSnapshot $snapshot): bool
    {
        if (!$snapshot->is_verified) {
            Notification::make()
                ->title('Chặn phát hành')
                ->body('⚠️ Phiên bản này chưa lưu lời thoại khớp audio. Mở **Sửa lời thoại** và bấm **Lưu lời thoại**.')
                ->danger()
                ->send();

            return false;
        }

        if ($snapshot->lines()->count() === 0) {
            Notification::make()
                ->title('Chặn phát hành')
                ->body('⚠️ Chưa có dòng lời. Mở **' . \App\Filament\Support\CmsContentLabels::TACH_DONG_LOI . '** → bấm **' . \App\Filament\Support\CmsContentLabels::TAO_CAC_DOAN_LOI . '** trước khi phát hành.')
                ->danger()
                ->send();

            return false;
        }

        $cloze = $snapshot->clozeExercises()->first();
        if (!$cloze) {
            Notification::make()
                ->title('Chặn phát hành')
                ->body('⚠️ Chưa thiết kế bài chép chính tả. Vui lòng mở **Công cụ hỗ trợ** → chọn **Tạo bài chép chính tả** trước.')
                ->danger()
                ->send();

            return false;
        }

        $blankMap = $cloze->blank_map ?? [];
        $hasBlanks = !empty($blankMap['easy']) || !empty($blankMap['hard']) || !empty($blankMap['hint']);
        if (!$hasBlanks) {
            Notification::make()
                ->title('Chặn phát hành')
                ->body('⚠️ Bài chép chính tả chưa chọn từ ẩn (ô trống). Vui lòng mở **Công cụ hỗ trợ** → chọn **Thiết kế bài chép chính tả** để đục lỗ ít nhất 1 từ.')
                ->danger()
                ->send();

            return false;
        }

        return true;
    }

    protected function resolveWorkingSnapshotClozeExercise(): ?\App\Models\ClozeExercise
    {
        $snapshot = $this->getWorkingSnapshot();
        if (!$snapshot) {
            return null;
        }

        return \App\Models\ClozeExercise::query()
            ->where('audio_id', $this->record->id)
            ->where('audio_snapshot_id', $snapshot->id)
            ->first();
    }

    protected function afterSave(): void
    {
        app(\App\Services\Audio\AudioDurationTagService::class)
            ->syncForAudio($this->record->fresh());

        $pendingSnapshot = \App\Models\AudioSnapshot::where('audio_id', $this->record->id)
            ->where('status', 'pending_publish')
            ->first();

        if ($pendingSnapshot) {
            app(\App\Services\Audio\SnapshotPublisher::class)->promoteToPublished($pendingSnapshot);
            session(['audio_working_snap_' . $this->record->id => $pendingSnapshot->id]);
            $this->workingSnapshotId = $pendingSnapshot->id;
            $this->refreshAfterSnapshotMutation(refillForm: true);
            Notification::make()
                ->title("🚀 Đã phát hành phiên bản v{$pendingSnapshot->version} lên app!")
                ->body('Người dùng mobile đã có thể xem nội dung mới nhất.')
                ->success()
                ->send();
        }

        try {
            app(\App\Services\Media\CloudinaryMediaService::class)->normalizeRegisteredAssets($this->record->fresh());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[EditAudio] Cloudinary folder normalize skipped', [
                'audio_id' => $this->record->id,
                'error' => $e->getMessage(),
            ]);
        }
    }


    public function cancelPendingPublish(string $snapshotId): void
    {
        $snapshot = \App\Models\AudioSnapshot::where('id', $snapshotId)
            ->where('audio_id', $this->record->id)
            ->where('status', 'pending_publish')
            ->firstOrFail();

        $snapshot->update(['status' => 'draft']);

        $this->refreshAfterSnapshotMutation();
        Notification::make()
            ->title('↩ Đã hủy chờ phát hành — phiên bản quay về bản nháp.')
            ->info()
            ->send();
    }


    public function archiveSnapshot(string $snapshotId): void
    {
        $snapshot = \App\Models\AudioSnapshot::findOrFail($snapshotId);

        if ($this->record->current_snapshot_id === $snapshot->id) {
            Notification::make()->title('Không thể lưu trữ')->body('Phiên bản đang phát hành trên app — không thể lưu trữ.')->warning()->send();
            return;
        }

        $snapshot->update(['status' => 'archived']);

        $this->refreshAfterSnapshotMutation();
        Notification::make()->title("Đã đưa v{$snapshot->version} vào lưu trữ")->success()->send();
    }

    protected function beforeSave(): void
    {
        $data = $this->form->getState();
        $isNewlyApproved = ($data['status'] ?? null) === 'approved'
            && $this->record->status !== 'approved';

        if ($isNewlyApproved) {
            if (!auth()->user()?->can('approve_audios')) {
                Notification::make()
                    ->title('Không có quyền')
                    ->body('Bạn chưa được cấp quyền phê duyệt bài nghe.')
                    ->danger()
                    ->send();
                $this->halt();
            }

            if (!$this->assertCanApproveWorkingSnapshot()) {
                $this->halt();
            }

        }
    }


    protected function assertCanApproveWorkingSnapshot(): bool
    {
        $workingSnap = $this->getWorkingSnapshot();

        if (!$workingSnap || !$workingSnap->is_verified) {
            Notification::make()
                ->title('Chặn phê duyệt')
                ->body('⚠️ Bài nghe này chưa có kịch bản khớp audio thành công. Vui lòng mở **Sửa lời thoại** và bấm **Lưu lời thoại** để khớp lời trước khi duyệt!')
                ->danger()
                ->persistent()
                ->send();

            return false;
        }

        return true;
    }


}
