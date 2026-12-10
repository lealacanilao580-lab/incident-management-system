<?php
/**
 * Small presentation helpers for the resident Profile and Notifications pages.
 *
 * Relative times ("4 min ago") are calculated by MySQL and passed in as
 * seconds, so they stay correct even when PHP and MySQL use different
 * time zones.
 */

if (!function_exists('rp_time_ago')) {

    /**
     * "Just now", "4 min ago", "3 hr ago", "Yesterday", "3 days ago", "Dec 5".
     *
     * @param int|string|null $ageSeconds seconds since the event (from MySQL)
     * @param string|null     $datetime   the stored timestamp, used for older dates
     */
    function rp_time_ago($ageSeconds, ?string $datetime): string
    {
        $timestamp = $datetime ? strtotime($datetime) : false;

        if ($ageSeconds === null || $ageSeconds === '') {
            return $timestamp ? date('M j', $timestamp) : '';
        }

        $age = max(0, (int) $ageSeconds);

        if ($age < 60) {
            return 'Just now';
        }
        if ($age < 3600) {
            return (int) floor($age / 60) . ' min ago';
        }
        if ($age < 86400) {
            return (int) floor($age / 3600) . ' hr ago';
        }

        $days = (int) floor($age / 86400);
        if ($days === 1) {
            return 'Yesterday';
        }
        if ($days < 7) {
            return $days . ' days ago';
        }
        if (!$timestamp) {
            return '';
        }

        return date(date('Y', $timestamp) === date('Y') ? 'M j' : 'M j, Y', $timestamp);
    }

    /** Label, icon and colour tone for each notification type. */
    function rp_notification_meta(string $type): array
    {
        $map = [
            'Incident Submitted'        => ['Report received', 'file',    'neutral'],
            'Incident Verified'         => ['Report verified', 'shield',  'green'],
            'Team Assigned'             => ['Team assigned',   'users',   'blue'],
            'Assignment Status Updated' => ['Response update', 'siren',   'orange'],
            'Incident Status Updated'   => ['Status update',   'refresh', 'neutral'],
            'Incident Resolved'         => ['Report resolved', 'check',   'green'],
            'Incident Rejected'         => ['Report rejected', 'x',       'red'],
        ];

        return $map[$type] ?? [$type, 'bell', 'neutral'];
    }

    /** Inline stroke icons (inherit the text colour). */
    function rp_icon(string $name, int $size = 20): string
    {
        $paths = [
            'arrow'   => '<path d="M5 12h14M13 6l6 6-6 6"/>',
            'file'    => '<path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6M12 18v-6M9 15h6"/>',
            'shield'  => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/>',
            'users'   => '<path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.9M16 3.1a4 4 0 010 7.8"/>',
            'siren'   => '<path d="M7 18v-6a5 5 0 0110 0v6"/><path d="M5 21h14M12 2v2M4.2 5.2l1.4 1.4M19.8 5.2l-1.4 1.4"/>',
            'refresh' => '<path d="M21 12a9 9 0 01-15.5 6.2L3 16"/><path d="M3 12a9 9 0 0115.5-6.2L21 8"/><path d="M21 3v5h-5M3 21v-5h5"/>',
            'check'   => '<circle cx="12" cy="12" r="10"/><path d="M8 12.5l3 3 5-6"/>',
            'x'       => '<circle cx="12" cy="12" r="10"/><path d="M15 9l-6 6M9 9l6 6"/>',
            'bell'    => '<path d="M18 8a6 6 0 00-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 01-3.4 0"/>',
            'send'    => '<path d="M22 2L11 13M22 2l-7 20-4-9-9-4z"/>',
            'user'    => '<path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/>',
            'lock'    => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/>',
        ];

        $body = $paths[$name] ?? $paths['bell'];

        return '<svg class="rp-ic" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" '
            . 'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . $body . '</svg>';
    }
}
