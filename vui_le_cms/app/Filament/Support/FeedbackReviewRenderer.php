<?php

namespace App\Filament\Support;

use App\Models\Audio;
use App\Models\Playlist;
use App\Models\Report;
use App\Models\Suggestion;
use Illuminate\Support\HtmlString;

final class FeedbackReviewRenderer
{
    public static function report(?Report $record, bool $canProcess = false): HtmlString
    {
        if (! $record) {
            return new HtmlString('');
        }

        $links = self::linksHtml([
            CmsEntityUrls::userCardHtml($record->reporter, 'Người gửi báo cáo'),
            CmsEntityUrls::userCardHtml($record->reportable?->user, 'Chủ sở hữu nội dung', 'danger'),
        ]);

        $meta = self::metaBar(
            [
                ['tone' => $record->statusBadgeTone(), 'label' => $record->statusLabel()],
                ['tone' => 'info', 'label' => $record->typeLabel()],
            ],
            [
                ['label' => 'Lý do', 'value' => $record->reasonLabel()],
                ['label' => 'Báo cáo lúc', 'value' => $record->created_at?->format('d/m/Y H:i') ?? '—'],
            ],
        );

        $main = self::summaryCard('Nội dung vi phạm', self::reportViolationHtml($record));

        if (filled($record->description)) {
            $main .= self::summaryCard('Mô tả từ người gửi', self::quoteHtml($record->description));
        }

        $aside = self::summaryCard('Xử lý báo cáo', self::reportAsideBodyHtml($record, $canProcess), 'cms-cloze-review__aside-card');

        return self::wrapLayout($links, $meta, $main, $aside);
    }

    public static function suggestion(?Suggestion $record, bool $canProcess = false): HtmlString
    {
        if (! $record) {
            return new HtmlString('');
        }

        $links = self::linksHtml([
            CmsEntityUrls::userCardHtml($record->user, 'Người gửi góp ý'),
        ]);

        $meta = self::metaBar(
            [
                ['tone' => $record->statusBadgeTone(), 'label' => $record->statusLabel()],
            ],
            [
                ['label' => 'Gửi lúc', 'value' => $record->created_at?->format('d/m/Y H:i') ?? '—'],
            ],
        );

        $mainBody = "
            <div class='cms-cloze-review__label'>Tiêu đề</div>
            <div class='cms-cloze-review__text-title'>" . e($record->title ?: '—') . "</div>
            <div class='cms-cloze-review__label cms-cloze-review__label--spaced'>Nội dung</div>
            " . self::quoteHtml($record->content);

        $main = self::summaryCard('Nội dung góp ý', $mainBody);
        $aside = self::summaryCard('Xử lý góp ý', self::suggestionAsideBodyHtml($record, $canProcess), 'cms-cloze-review__aside-card');

        return self::wrapLayout($links, $meta, $main, $aside);
    }

    private static function wrapLayout(string $links, string $meta, string $main, string $aside): HtmlString
    {
        return new HtmlString("
            <div class='cms-cloze-review'>
                {$links}
                {$meta}
                <div class='cms-cloze-review__columns'>
                    <div class='cms-cloze-review__main'>{$main}</div>
                    <aside class='cms-cloze-review__aside'>{$aside}</aside>
                </div>
            </div>
        ");
    }


    private static function linksHtml(array $cards): string
    {
        $html = collect($cards)
            ->map(fn ($card) => $card instanceof HtmlString ? $card->toHtml() : (string) $card)
            ->implode('');

        return "<div class='cms-cloze-review__links'>{$html}</div>";
    }


    private static function metaBar(array $badges, array $items): string
    {
        $badgeHtml = collect($badges)
            ->map(fn (array $badge) => '<span class="cms-badge cms-badge--' . e($badge['tone']) . '">' . e($badge['label']) . '</span>')
            ->implode('');

        $itemsHtml = collect($items)
            ->map(fn (array $item) => '<span class="cms-cloze-review__meta-item">'
                . e($item['label']) . ': <strong>' . e($item['value']) . '</strong></span>')
            ->implode('');

        return "<div class='cms-cloze-review__meta'>{$badgeHtml}{$itemsHtml}</div>";
    }

    private static function summaryCard(string $title, string $body, ?string $extraClass = null): string
    {
        $class = trim('cms-summary-card cms-summary-card--flush ' . ($extraClass ?? ''));

        return "
            <div class='{$class}'>
                <div class='cms-summary-card__title'>" . e($title) . "</div>
                {$body}
            </div>
        ";
    }

    private static function reportViolationHtml(Report $record): string
    {
        return match ($record->typeKey()) {
            'audio' => self::renderCard(CmsEntityUrls::audioCardHtml($record->reportable, 'Bài nghe bị báo cáo')),
            'comment' => self::quoteHtml($record->reportable?->content)
                . "<div class='cms-cloze-review__related'>" . self::renderCard(CmsEntityUrls::audioCardHtml($record->reportable?->audio, 'Bài nghe liên quan')) . '</div>',
            'playlist' => self::renderCard(CmsEntityUrls::playlistCardHtml($record->reportable, 'Playlist bị báo cáo')),
            default => "<div class='cms-empty cms-empty--dashed'>Không xác định được nội dung bị báo cáo</div>",
        };
    }

    private static function reportAsideBodyHtml(Report $record, bool $canProcess): string
    {
        return view('filament.components.report-moderation-aside', [
            'record' => $record,
            'canProcess' => $canProcess,
        ])->render();
    }

    private static function suggestionAsideBodyHtml(Suggestion $record, bool $canProcess): string
    {
        $steps = self::suggestionStepsHtml($record);

        if (! $canProcess) {
            return $steps . "<div class='cms-cloze-review__hint cms-cloze-review__hint--spaced'>Bạn chỉ có quyền xem góp ý này.</div>";
        }

        $actions = match (true) {
            $record->isOpen() => self::actionButton('start_progress', 'Nhận xử lý', 'brand')
                . self::actionButton('close_suggestion', 'Đóng góp ý', 'brand'),
            $record->isInProgress() => self::actionButton('close_suggestion', 'Đóng góp ý', 'brand'),
            $record->isClosed() => self::actionButton('reopen_suggestion', 'Mở lại góp ý', 'ghost'),
            default => '',
        };

        $hint = match (true) {
            $record->isOpen() => 'Tiếp nhận góp ý trước khi xử lý, hoặc đóng nếu đã xong.',
            $record->isInProgress() => 'Góp ý đang được xử lý — đóng khi hoàn tất.',
            $record->isClosed() => 'Góp ý đã đóng — mở lại nếu cần xem xét thêm.',
            default => '',
        };

        return $steps
            . "<div class='cms-cloze-review__hint cms-cloze-review__hint--spaced'>" . e($hint) . "</div>"
            . "<div class='cms-cloze-review__actions'>{$actions}</div>";
    }

    private static function suggestionStepsHtml(Suggestion $record): string
    {
        $steps = [
            'open' => 'Chờ xử lý',
            'in_progress' => 'Đang xử lý',
            'closed' => 'Đã đóng',
        ];

        $current = $record->status;
        $items = [];
        $passed = true;
        $stepNumber = 0;

        foreach ($steps as $key => $label) {
            $stepNumber++;
            $modifier = 'cms-cloze-review__summary-item--muted';

            if ($key === $current) {
                $modifier = 'cms-cloze-review__summary-item--active';
                $passed = false;
            } elseif ($passed) {
                $modifier = 'cms-cloze-review__summary-item--correct';
            }

            $items[] = "
                <div class='cms-cloze-review__summary-item {$modifier}'>
                    <div class='cms-cloze-review__summary-count'>{$stepNumber}</div>
                    <div class='cms-cloze-review__summary-label'>" . e($label) . '</div>
                </div>
            ';

            if ($key !== 'closed') {
                $items[] = "<div class='cms-cloze-review__summary-divider' aria-hidden='true'></div>";
            }
        }

        return "<div class='cms-cloze-review__summary cms-cloze-review__summary--steps'>" . implode('', $items) . '</div>';
    }

    private static function renderCard(HtmlString|string $card): string
    {
        return $card instanceof HtmlString ? $card->toHtml() : (string) $card;
    }

    private static function actionButton(string $action, string $label, string $tone): string
    {
        return '<button type="button" class="cms-cloze-review__action-btn cms-cloze-review__action-btn--'
            . e($tone) . '" wire:click="mountAction(\'' . $action . '\')">'
            . e($label) . '</button>';
    }

    public static function quoteHtml(?string $text): string
    {
        $body = nl2br(e(trim((string) $text) !== '' ? $text : '—'));

        return "<div class='cms-cloze-review__quote'>{$body}</div>";
    }
}
