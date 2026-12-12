<?php

namespace App\View;

use App\Dockyard\Support\Message;
use Illuminate\Support\Carbon;

/**
 * The badge in a running project's header that says whether its site
 * answers, from the last check the supervisor published
 * (docs/arquitectura/miniaturas.md#en-la-vista-del-proyecto): its label,
 * tone, icon and tooltip. It never requests the site.
 */
final readonly class SiteBadge
{
    private function __construct(
        public string $label,
        public string $tone,
        public string $icon,
        public string $hint,
    ) {}

    /**
     * The badge for $check, the site's last published check (null: none
     * yet), checked again every $interval seconds.
     *
     * @param  array{reachable: bool, status: int|null, error: Message|null, failed: bool, since: int}|null  $check
     */
    public static function of(?array $check, int $interval, LocalTime $time): self
    {
        if ($check === null) {
            return new self(__('Checking site…'), 'info', 'loading', __('Checking whether the site answers through the router.'));
        }

        $status = $check['status'];
        $replace = [
            'status' => $status,
            'time' => self::since($check['since'], $time),
            'interval' => "{$interval}s",
        ];

        return match (true) {
            $check['failed'] => new self(
                __('Could not check the site'),
                'neutral',
                'signal',
                __('Dockyard could not run the check since :time. Tries again every :interval.', $replace),
            ),
            $check['reachable'] && $status !== null && $status >= 500 => new self(
                __('The app answers :status', ['status' => $status]),
                'warning',
                'signal',
                __('The app answers with its own error page (:status) since :time. Checked again every :interval.', $replace),
            ),
            $check['reachable'] => new self(
                __('Site reachable'),
                'success',
                'signal',
                __('Answers :status since :time. Checked again every :interval.', $replace),
            ),
            default => new self(
                $status !== null ? __('Not responding (:status)', ['status' => $status]) : __('Not responding'),
                'danger',
                'signal',
                __(':reason Since :time. Retries every :interval.', [
                    ...$replace,
                    'reason' => $check['error']?->localized() ?? __('The router answered :status.', ['status' => $status]),
                ]),
            ),
        };
    }

    /**
     * When the result began: the time alone when it was today, with its day
     * when it was before.
     */
    private static function since(int $timestamp, LocalTime $time): string
    {
        $since = Carbon::createFromTimestamp($timestamp);

        if ($time->date($since) === $time->date(now())) {
            return $time->time($since);
        }

        return __(':time on :date', ['time' => $time->time($since), 'date' => $time->date($since)]);
    }
}
