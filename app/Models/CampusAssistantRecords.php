<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

/** Read-only facts from the same sources as the Campus Admin panel. */
class CampusAssistantRecords
{
    public const SECTIONS = [
        'dashboard' => ['admin', 'Dashboard'],
        'reviews' => ['admin/reviews', 'Review Queue'],
        'calendar' => ['admin/calendar', 'Campus Calendar'],
        'analytics' => ['admin/analytics', 'Analytics'],
        'history' => ['admin/history', 'Removed events'],
    ];

    private const ROW_LIMIT = 30;

    public function __construct(private BaseConnection $db)
    {
    }

    public static function dateRange(mixed $from, mixed $through): ?array
    {
        foreach ([$from, $through] as $date) {
            if (! is_string($date) || ! preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $date)) {
                return null;
            }
            [$year, $month, $day] = array_map('intval', explode('-', $date));
            if (! checkdate($month, $day, $year)) {
                return null;
            }
        }
        return $from <= $through ? compact('from', 'through') : null;
    }

    public function read(array $sections, ?array $range, string $search, int $reviewerId, DateTimeImmutable $now, ?array $attendanceRange): array
    {
        $facts = [];
        $sources = [];
        $queue = null;
        foreach ($sections as $section) {
            [$route, $label] = self::SECTIONS[$section];
            switch ($section) {
                case 'dashboard':
                case 'reviews':
                    $queue ??= (new EventReview($this->db))->queue($reviewerId);
                    $pending = array_values(array_filter($queue, static fn (array $event): bool =>
                        ($section === 'dashboard' || $range === null
                            || ($event['date'] >= $range['from'] && $event['date'] <= $range['through']))
                        && self::matches($event, $search)));
                    $facts[$section] = ['pending' => $this->sample($pending)];
                    if ($section === 'dashboard') {
                        $schedule = new CampusSchedule($this->db);
                        $weekStart = $now->modify('monday this week');
                        $weekEnd = $weekStart->modify('+6 days')->format('Y-m-d');
                        $events = $schedule->between($weekStart->format('Y-m-d'));
                        $approved = array_values(array_filter($events, static fn (array $event): bool =>
                            $event['date'] <= $weekEnd && $event['schedule_status'] !== 'pending' && self::matches($event, $search)));
                        $conflicts = array_values(array_filter(CampusSchedule::conflicts($events), static fn (array $pair): bool =>
                            ! EventDiscovery::hasStarted($pair[1]) && self::pairMatches($pair, $search)));
                        $facts[$section] += [
                            'approvedThrough' => $weekEnd, 'approvedFrom' => $weekStart->format('Y-m-d'),
                            'approved' => $this->sample($approved),
                            'upcomingConflicts' => $this->sampleConflicts($conflicts),
                        ];
                    } elseif ($pending !== []) {
                        $first = $pending[0]['date'];
                        $last = $pending[array_key_last($pending)]['date'];
                        $events = (new CampusSchedule($this->db))->between($first, $last);
                        $ids = array_fill_keys(array_column($pending, 'event_id'), true);
                        $pairs = array_values(array_filter(CampusSchedule::conflicts($events), static fn (array $pair): bool =>
                            isset($ids[$pair[0]['event_id']]) || isset($ids[$pair[1]['event_id']])));
                        $facts[$section]['conflicts'] = $this->sampleConflicts($pairs);
                    }
                    break;
                case 'calendar':
                    $calendarRange = $range ?? [
                        'from' => $now->format('Y-m-01'), 'through' => $now->format('Y-m-t'),
                    ];
                    $events = (new CampusSchedule($this->db))->between($calendarRange['from'], $calendarRange['through']);
                    $bookings = array_values(array_filter($events, static fn (array $event): bool => self::matches($event, $search)));
                    $pairs = array_values(array_filter(CampusSchedule::conflicts($events), static fn (array $pair): bool =>
                        self::pairMatches($pair, $search)));
                    $facts[$section] = ['range' => $calendarRange, 'bookings' => $this->sample($bookings),
                        'conflicts' => $this->sampleConflicts($pairs)];
                    $route .= '?' . http_build_query(['date' => $calendarRange['from']]);
                    break;
                case 'analytics':
                    if ($attendanceRange === null) {
                        $facts[$section] = ['requiresDates' => true];
                        break;
                    }
                    $report = (new CampusAttendance($this->db))->between($attendanceRange['from'], $attendanceRange['through'], $now, $search);
                    $facts[$section] = [
                        'range' => $attendanceRange,
                        'eventTitleFilter' => $search,
                        'registrations' => $report['registrations'], 'checkIns' => $report['checkIns'],
                        'completed' => $this->sample($report['completed']),
                        'scheduled' => $this->sample($report['scheduled']),
                    ];
                    $route .= '?' . http_build_query($attendanceRange);
                    break;
                case 'history':
                    $utc = new DateTimeZone('UTC');
                    $removedBetween = $range === null ? null : [
                        'from' => (new DateTimeImmutable($range['from'], $now->getTimezone()))->setTimezone($utc)->format('Y-m-d H:i:s'),
                        'through' => (new DateTimeImmutable($range['through'] . ' 23:59:59', $now->getTimezone()))
                            ->setTimezone($utc)->format('Y-m-d H:i:s'),
                    ];
                    $page = (new RemovedEventHistory($this->db))->page(1, self::ROW_LIMIT, $search, $removedBetween);
                    $facts[$section] = ['removalDateRange' => $range, 'events' => $this->sample($page['events'], (int) $page['total'])];
                    break;
            }
            $sources[] = ['url' => site_url($route), 'label' => $label];
        }
        return compact('facts', 'sources');
    }

    private static function matches(array $event, string $search): bool
    {
        return $search === '' || mb_stripos($event['title'], $search) !== false
            || mb_stripos($event['venue'], $search) !== false
            || mb_stripos($event['organizer'], $search) !== false;
    }

    private static function pairMatches(array $pair, string $search): bool
    {
        return self::matches($pair[0], $search) || self::matches($pair[1], $search);
    }

    private function sample(array $rows, ?int $total = null): array
    {
        $fields = array_flip(['title', 'date', 'start_time', 'end_time', 'venue', 'organizer', 'category',
            'attendees', 'submitted_at', 'removed_at', 'resubmitted', 'registration_status', 'schedule_status', 'registrations', 'check_ins']);
        return [
            'total' => $total ?? count($rows),
            'rows' => array_map(static fn (array $row): array => array_intersect_key($row, $fields), array_slice($rows, 0, self::ROW_LIMIT)),
        ];
    }

    private function sampleConflicts(array $pairs): array
    {
        return [
            'total' => count($pairs),
            'pairs' => array_map(fn (array $pair): array => $this->sample($pair)['rows'], array_slice($pairs, 0, self::ROW_LIMIT)),
        ];
    }
}
