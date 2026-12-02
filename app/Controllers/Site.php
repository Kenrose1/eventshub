<?php

namespace App\Controllers;

use App\Libraries\EmailVerification;
use App\Libraries\PasswordReset;
use App\Models\CampusAttendance;
use App\Models\CampusSchedule;
use App\Models\UserModel;
use App\Models\EventWorkspace;
use App\Models\EventDiscovery;
use App\Models\EventReview;
use App\Models\EventListing;
use App\Models\EventCalendar;
use App\Models\RemovedEventHistory;
use CodeIgniter\HTTP\ResponseInterface;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Render the requested page and pass its data to the shared layout.
 */
class Site extends BaseController
{
    private function render(string $view, string $title, string $activePage, array $extra = []): string
    {
        $this->response->noCache();
        return view('layouts/main', array_merge([
            'currentUser' => $extra['currentUser'] ?? (new UserModel())->sessionProfile(),
            'workspace'   => null,
            'title'       => $title,
            'activePage'  => $activePage,
            'contentView' => $view,
            'eventId'     => '',
            'tab'         => 'details',
        ], $extra));
    }

    public function home(): string
    {
        $userId = (int) session()->get('accountId');
        $workspace = (new EventWorkspace())->forUser($userId);
        $studentEvents = $workspace['publicEvents'];
        // Surface ongoing events first, then prioritize upcoming events accepting registration.
        usort($studentEvents, static fn (array $a, array $b): int =>
            [$b['inProgress'], $b['registrationOpen']] <=> [$a['inProgress'], $a['registrationOpen']]);
        $ongoingCount = count(array_filter($studentEvents, static fn (array $event): bool => $event['inProgress']));
        $studentEvents = array_slice($studentEvents, 0, max(4, $ongoingCount));

        $today = $this->today()->format('Y-m-d');
        $upcoming = array_values(array_filter(
            EventWorkspace::listedEvents($workspace),
            static fn (array $event): bool => $event['date'] >= $today
        ));
        $selectedId = $this->request->getGet('milestone');
        $selected = $upcoming[0] ?? null;
        foreach ($upcoming as $event) {
            if ($event['id'] === $selectedId) {
                $selected = $event;
                break;
            }
        }

        return $this->render('pages/home', 'EventsHub — Find campus events or organize your own', 'home', [
            'workspace'          => $workspace,
            'studentEvents'      => $studentEvents,
            'teamEventIds'       => array_column($workspace['events'], 'id'),
            'upcoming'           => $upcoming,
            'selected'           => $selected,
        ]);
    }

    public function events(): string
    {
        $workspace = (new EventWorkspace())->forUser((int) session()->get('accountId'));
        return $this->render('pages/events', 'Events — EventsHub', 'events', [
            'workspace' => $workspace,
            'listing'   => (new EventListing())->page($workspace, $this->request->getGet()),
        ]);
    }

    public function event($eventId = null, $tab = 'details'): string
    {
        if (! is_string($eventId) || ! ctype_digit($eventId)
            || ! (new EventWorkspace())->canAccess($eventId, (int) session()->get('accountId'))) {
            return $this->notFound();
        }
        return $this->render('pages/event', 'Event Workspace — EventsHub', 'events', [
            'workspace' => (new EventWorkspace())->forUser((int) session()->get('accountId'), $tab === 'planner' ? $eventId : null),
            'eventId' => $eventId,
            'tab'     => is_string($tab) && in_array($tab, ['details', 'planner', 'tasks', 'reports'], true) ? $tab : 'details',
        ]);
    }

    public function eventInfo(string $eventId): string
    {
        $discovery = new EventDiscovery();
        $event = $discovery->find($eventId);
        if ($event === null) {
            return $this->notFound();
        }
        // Public event details are available only for already-published events.
        $review = (new EventReview(db_connect()))->latest($eventId);
        $reviewState = EventReview::state($review['status'] ?? null, 'closed');
        $event['hasApproval'] = EventReview::canPublish($reviewState);
        $event['approvedAt'] = EventReview::approvalTimestamp($reviewState, $review['reviewed_at'] ?? null);
        $userId = (int) session()->get('accountId');
        $ticket = session()->getFlashdata('registrationTicket');

        return $this->render('pages/event_info', $event['title'] . ' — EventsHub', 'events', [
            'publicEvent'       => $event,
            'alreadyRegistered' => $userId > 0 && $discovery->isRegistered($eventId, $userId),
            'workspaceAccess'   => (new EventWorkspace())->canAccess($eventId, $userId),
            'registrationError' => session()->getFlashdata('registrationError'),
            'ticketSent'        => ($ticket['eventId'] ?? null) === $eventId ? $ticket['sent'] : null,
        ]);
    }

    public function calendar(): string
    {
        $workspace = (new EventWorkspace())->forUser((int) session()->get('accountId'));
        return $this->render('pages/calendar', 'Calendar — EventsHub', 'calendar', [
            'workspace' => $workspace,
            'calendar'  => (new EventCalendar())->page($workspace, $this->request->getGet(), $this->today()),
        ]);
    }

    public function about(): string
    {
        return $this->render('pages/about', 'About Us — EventsHub', 'about-us');
    }

    private function adminPage(string $section, string $title, callable $data): string
    {
        $reviewer = (new UserModel())->sessionProfile();
        if (empty($reviewer['isAdmin'])) {
            return $this->notFound();
        }

        return $this->render('pages/admin_' . $section, $title . ' — EventsHub Admin', '', [
            'currentUser' => $reviewer,
            'adminSection' => $section,
        ] + $data((int) session()->get('accountId')));
    }

    public function adminDashboard(): string
    {
        return $this->adminPage('dashboard', 'Dashboard', function (int $reviewerId): array {
            $db = db_connect();
            $submissions = (new EventReview($db))->queue($reviewerId);
            $weekStart = $this->today()->modify('monday this week');
            $weekEnd = $weekStart->modify('+6 days')->format('Y-m-d');
            $events = (new CampusSchedule($db))->between($weekStart->format('Y-m-d'));
            $conflicts = array_filter(CampusSchedule::conflicts($events), static fn (array $pair): bool =>
                ! EventDiscovery::hasStarted($pair[1]));
            $approved = array_filter($events, static fn (array $event): bool =>
                $event['date'] <= $weekEnd && $event['schedule_status'] !== 'pending');

            return [
                'submissions' => array_slice($submissions, 0, 4),
                'pendingCount' => count($submissions),
                'conflicts' => array_slice($conflicts, 0, 4),
                'conflictCount' => count($conflicts),
                'approved' => $approved,
                'publishedCount' => count(array_filter($approved, static fn (array $event): bool =>
                    $event['schedule_status'] === 'published')),
                'thisWeekCount' => count($events),
            ];
        });
    }

    public function adminReviews(): string
    {
        return $this->adminPage('reviews', 'Event review queue', fn (int $reviewerId): array => [
            'queue' => $this->reviewQueueData($reviewerId),
            'reviewNotice' => session()->getFlashdata('adminReviewNotice'),
            'reviewError' => session()->getFlashdata('adminReviewError'),
        ]);
    }

    public function adminReviewQueue(): ResponseInterface
    {
        $this->response->noCache();
        if (empty((new UserModel())->sessionProfile()['isAdmin'])) {
            return $this->response->setStatusCode(404)->setJSON(['error' => 'Review queue unavailable.']);
        }

        $data = $this->reviewQueueData((int) session()->get('accountId'));
        return $this->response->setJSON([
            'html' => view('components/admin_review_queue', $data, ['saveData' => false]),
        ]);
    }

    private function reviewQueueData(int $reviewerId): array
    {
        $db = db_connect();
        $submissions = (new EventReview($db))->queue($reviewerId);
        $dates = array_column($submissions, 'date');
        $schedule = $dates === [] ? [] : (new CampusSchedule($db))->between($dates[0], $dates[array_key_last($dates)]);

        return [
            'submissions' => $submissions,
            'conflictsByEvent' => CampusSchedule::conflictsByEvent(CampusSchedule::conflicts($schedule)),
        ];
    }

    public function adminCalendar(): string
    {
        return $this->adminPage('calendar', 'Campus calendar', function (int $reviewerId): array {
            $calendar = (new EventCalendar())->range(['date' => $this->request->getGet('date')], $this->today());
            $dates = array_keys($calendar['days']);
            $last = $dates[array_key_last($dates)];
            // At December 9999 the trailing calendar cells are beyond MySQL's DATE range.
            $events = (new CampusSchedule(db_connect()))->between(
                max($dates[0], '1000-01-01'),
                strlen($last) > 10 ? '9999-12-31' : $last
            );
            foreach ($events as $event) {
                $calendar['days'][$event['date']]['events'][] = $event;
            }

            return [
                'calendar' => $calendar,
                'reviewerId' => $reviewerId,
                'conflictsByEvent' => CampusSchedule::conflictsByEvent(CampusSchedule::conflicts($events)),
            ];
        });
    }

    public function adminAnalytics(): string
    {
        return $this->adminPage('analytics', 'Attendance analytics', function (): array {
            $now = new DateTimeImmutable('now', new DateTimeZone(config('App')->appTimezone));
            $from = $this->request->getGet('from');
            $through = $this->request->getGet('through');
            if ($from === null && $through === null) {
                $from = $now->format('Y-m-01');
                $through = $now->format('Y-m-d');
            }

            $from = $this->attendanceDate($from);
            $through = $this->attendanceDate($through);
            $error = match (true) {
                $from === '' || $through === '' => 'Enter a valid start date and end date.',
                $from > $through => 'The end date must be on or after the start date.',
                default => null,
            };

            return [
                'from' => $from,
                'through' => $through,
                'rangeError' => $error,
                'attendance' => $error === null ? (new CampusAttendance(db_connect()))->between($from, $through, $now) : null,
            ];
        });
    }

    public function adminHistory(): string
    {
        return $this->adminPage('history', 'Removed event history', function (): array {
            $page = $this->request->getGet('page');
            $page = is_string($page) && preg_match('/^[1-9][0-9]{0,5}$/D', $page) ? (int) $page : 1;
            return [
                'history' => (new RemovedEventHistory(db_connect()))->page($page),
                'historyNotice' => session()->getFlashdata('historyNotice'),
                'historyError' => session()->getFlashdata('historyError'),
            ];
        });
    }

    private function attendanceDate(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $value)) {
            return '';
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year) ? $value : '';
    }

    public function account(): string
    {
        $eventId = $this->request->getGet('register');
        $destination = is_string($eventId) && ctype_digit($eventId) ? "events/{$eventId}/info" : 'home';
        return $this->render('pages/account', 'Account — EventsHub', 'account', [
            'afterSignIn' => parse_url(site_url($destination), PHP_URL_PATH),
            'passwordSettings' => $this->request->getGet('section') === 'password',
            'verification' => (new EmailVerification())->status(),
            'passwordReset' => (new PasswordReset())->status(),
        ]);
    }

    private function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today', new DateTimeZone(config('App')->appTimezone));
    }

    public function notFound(): string
    {
        service('response')->setStatusCode(404);
        return $this->render('pages/not_found', 'Page Not Found — EventsHub', '');
    }
}
