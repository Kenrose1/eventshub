<?php

namespace App\Models;

/** Read the records used by the event list, schedule, and workspace together. */
class EventWorkspace
{
    private const ACCESS = '(e.organizer_id=? OR EXISTS (SELECT 1 FROM event_tasks t
        JOIN task_assignees a ON a.task_id=t.id WHERE t.event_id=e.id AND a.user_id=?))';
    public const PLANNING_RECORD_LIMIT = 20;
    public const PLAN_CHECK_LIMIT = 150;

    public static function listedEvents(array $workspace, bool $archived = false): array
    {
        $events = [];
        foreach ($archived ? [] : $workspace['publicEvents'] as $event) {
            $events[$event['id']] = $event + ['workspaceAccess' => false];
        }
        foreach ($workspace['events'] as $event) {
            if (($event['archived'] ?? false) !== $archived) {
                continue;
            }
            $events[$event['id']] = $event + ['workspaceAccess' => true] + ($events[$event['id']] ?? []);
        }
        usort($events, static fn (array $a, array $b): int =>
            [$a['date'], $a['startTime'], $a['id']] <=> [$b['date'], $b['startTime'], $b['id']]);

        return $events;
    }

    public function canAccess(string $eventId, int $userId): bool
    {
        return $userId > 0 && db_connect()->query(
            'SELECT 1 FROM events e WHERE e.id=? AND e.removed_at IS NULL AND ' . self::ACCESS,
            [$eventId, $userId, $userId]
        )->getNumRows() > 0;
    }

    /** Read only the planning fields needed for one authorized event. */
    public function planningRecords(string $eventId, int $userId): ?array
    {
        $db = db_connect();
        $event = $db->query(
            'SELECT e.title, e.date, e.start_time, e.category FROM events e WHERE e.id=? AND e.removed_at IS NULL AND ' . self::ACCESS,
            [$eventId, $userId, $userId]
        )->getRowArray();
        if ($event === null) {
            return null;
        }

        // Include one extra row to detect truncation. Prioritize unfinished, dated work.
        $limit = self::PLANNING_RECORD_LIMIT + 1;
        $tasks = $db->table('event_tasks t')
            ->select('t.id, t.title, t.due_date, t.status')
            ->select('EXISTS (SELECT 1 FROM task_assignees a WHERE a.task_id=t.id) AS assigned', false)
            ->where('t.event_id', $eventId)
            ->orderBy("t.status = 'Completed', t.due_date IS NULL", '', false)
            ->orderBy('t.due_date')->orderBy('t.id')->limit($limit)->get()->getResultArray();
        $requirements = $db->table('event_requirements')
            ->select('id, name, deadline, done')->where('event_id', $eventId)
            ->orderBy('done, deadline IS NULL', '', false)
            ->orderBy('deadline')->orderBy('id')->limit($limit)->get()->getResultArray();

        return ['event' => $event, 'tasks' => $tasks, 'requirements' => $requirements];
    }

    /** Only the organizer can review gaps. Include existing task links as context, not as confirmations. */
    public function planCheckRecords(string $eventId, int $userId): ?array
    {
        $db = db_connect();
        $event = $db->table('events')
            ->select('title, category, date, end_time, archived_at, auto_archive_exempt, budget_cents')
            ->where(['id' => $eventId, 'organizer_id' => $userId, 'removed_at' => null])->get()->getRowArray();
        if ($event === null) {
            return null;
        }
        if ($event['archived_at'] !== null || (! $event['auto_archive_exempt']
            && EventDiscovery::scheduledEnd($event['date'], $event['end_time'])->getTimestamp() <= time())) {
            throw new \DomainException('Restore this event before checking its plan.', 409);
        }

        $requirements = $db->table('event_requirements r')
            ->select('r.id, r.name, r.done')->select('LEFT(r.description, 500) AS description', false)
            ->join('event_plan_coverage c', 'c.requirement_id=r.id', 'left')
            ->where('r.event_id', $eventId)->where('c.requirement_id', null)
            ->orderBy('r.done')->orderBy('r.id')->limit(self::PLAN_CHECK_LIMIT + 1)->get()->getResultArray();
        $tasks = $db->table('event_tasks t')
            ->select('t.id, t.requirement_id, t.title, t.status, t.due_date, t.budget_cents, t.required_for_registration')
            ->select('LEFT(t.description, 500) AS description, LEFT(t.instructions, 500) AS instructions', false)
            ->select('EXISTS (SELECT 1 FROM task_assignees a WHERE a.task_id=t.id) AS assigned', false)
            ->where('t.event_id', $eventId)->orderBy('t.id')->limit(self::PLAN_CHECK_LIMIT + 1)->get()->getResultArray();
        if (count($tasks) > self::PLAN_CHECK_LIMIT || count($requirements) > self::PLAN_CHECK_LIMIT) {
            throw new \DomainException('This plan is too large for an AI check. Review its requirements and tasks manually.', 422);
        }
        return [
            'event' => ['title' => $event['title'], 'category' => $event['category'], 'date' => $event['date'],
                'budgetCents' => (int) $event['budget_cents']],
            'requirements' => $requirements,
            'tasks' => $tasks,
        ];
    }

    /**
     * Deterministic plan issues computed from the same records the AI review reads.
     * Facts only — no guessing. The AI only suggests possibly missing coverage.
     */
    public static function planChecks(array $planning, int $suggestionCount = 0): array
    {
        $eventDate = (string) $planning['event']['date'];
        $blocking = [];
        $quality = [];
        $allocated = 0;
        foreach ($planning['tasks'] as $task) {
            $id = (string) $task['id'];
            $done = $task['status'] === 'Completed';
            $allocated += max(0, (int) ($task['budget_cents'] ?? 0));
            if ($done) {
                continue;
            }
            if ((bool) $task['required_for_registration']) {
                $blocking[] = ['taskId' => $id, 'title' => $task['title']];
            }
            if (! (bool) $task['assigned']) {
                $quality[] = ['taskId' => $id, 'title' => $task['title'], 'kind' => 'unassigned'];
            }
            if ($task['due_date'] === null) {
                $quality[] = ['taskId' => $id, 'title' => $task['title'], 'kind' => 'no_deadline'];
            } elseif ($task['due_date'] > $eventDate) {
                $quality[] = ['taskId' => $id, 'title' => $task['title'], 'kind' => 'late_deadline'];
            }
            if (trim((string) $task['description']) === '' && trim((string) $task['instructions']) === '') {
                $quality[] = ['taskId' => $id, 'title' => $task['title'], 'kind' => 'no_details'];
            }
        }
        $budget = null;
        $total = (int) ($planning['event']['budgetCents'] ?? 0);
        if ($allocated > $total) {
            $budget = ['totalCents' => $total, 'allocatedCents' => $allocated, 'overByCents' => $allocated - $total];
        }
        $tasksCount = count($planning['tasks']);
        $requirementsCount = count($planning['requirements']);
        $penalty = min(100, 10 * count($blocking) + 4 * count($quality) + ($budget === null ? 0 : 10) + 5 * $suggestionCount);
        $state = $blocking !== [] ? 'blocked'
            : ($penalty > 0 ? 'needs_attention' : 'ready');
        if ($tasksCount === 0 && $requirementsCount === 0) {
            $state = 'empty';
        }

        return [
            'state' => $state,
            'readiness' => max(0, 100 - $penalty),
            'taskCount' => $tasksCount,
            'requirementCount' => $requirementsCount,
            'blocking' => $blocking,
            'quality' => $quality,
            'budget' => $budget,
        ];
    }

    public function attendanceTotals(array $eventIds): array
    {
        if ($eventIds === []) {
            return [];
        }
        $rows = db_connect()->table('event_registrations')
            ->select("event_id, COUNT(*) AS registered, COUNT(checked_in_at) AS total,
                COUNT(CASE WHEN checked_in_at IS NOT NULL AND check_in_method = 'qr' THEN 1 END) AS qr,
                COUNT(CASE WHEN checked_in_at IS NOT NULL AND check_in_method = 'search' THEN 1 END) AS byName", false)
            ->whereIn('event_id', $eventIds)->groupBy('event_id')->get()->getResultArray();
        $totals = array_fill_keys($eventIds, ['registered' => 0, 'total' => 0, 'qr' => 0, 'byName' => 0]);
        foreach ($rows as $row) {
            $eventId = $row['event_id'];
            unset($row['event_id']);
            $totals[$eventId] = array_map('intval', $row);
        }
        return $totals;
    }

    /** Private Checker records, called only after verifying event ownership. */
    public function roster(string $eventId, ?string $registrationId = null): array
    {
        $builder = db_connect()->table('event_registrations')
            ->select('id, name, token, checked_in_at, check_in_method')->where('event_id', $eventId);
        if ($registrationId !== null) {
            $builder->where('id', $registrationId);
        }
        $registrations = $checkIns = [];
        foreach ($builder->get()->getResultArray() as $row) {
            $id = (string) $row['id'];
            $registrations[] = ['id' => $id, 'eventId' => $eventId, 'name' => $row['name'], 'token' => $row['token']];
            if ($row['checked_in_at'] !== null) {
                $checkIns[] = ['id' => $id, 'registrationId' => $id, 'eventId' => $eventId,
                    'method' => $row['check_in_method'], 'checkedInAt' => str_replace(' ', 'T', $row['checked_in_at']) . 'Z'];
            }
        }
        return compact('registrations', 'checkIns');
    }

    public function forUser(?int $userId, ?string $checkerEventId = null): array
    {
        $discovery = new EventDiscovery();
        $state = ['events' => [], 'tasks' => [], 'requirements' => [], 'members' => [], 'registrations' => [], 'checkIns' => [],
            'publicEvents' => $discovery->active()];
        if (! $userId) {
            return $state;
        }
        $registered = array_flip($discovery->registeredEventIds($userId, array_column($state['publicEvents'], 'id')));
        foreach ($state['publicEvents'] as &$publicEvent) {
            $publicEvent['registered'] = isset($registered[$publicEvent['id']]);
        }
        unset($publicEvent);
        $db = db_connect();
        $events = $db->query("SELECT e.id, e.title, e.description, e.category, e.date, e.venue, e.attendees,
                e.budget_cents AS budgetCents, e.status, e.created_at AS createdAt, e.registration_status AS registrationStatus,
                e.start_time AS startTime, e.end_time AS endTime, e.archived_at AS archivedAt, e.approval_exempt,
                r.id AS reviewId, r.status AS reviewStatus, r.note AS reviewNote, r.reviewed_at AS reviewedAt, reviewer.name AS reviewerName,
                CONCAT('db-user-', u.id) AS createdByUserId, u.name AS organizer
            FROM events e JOIN users u ON u.id=e.organizer_id
            LEFT JOIN event_reviews r ON r.id=(SELECT id FROM event_reviews WHERE event_id=e.id ORDER BY id DESC LIMIT 1)
            LEFT JOIN users reviewer ON reviewer.id=r.reviewer_id
            WHERE e.removed_at IS NULL AND " . self::ACCESS . " ORDER BY e.date, e.start_time, e.id", [$userId, $userId])->getResultArray();
        $ids = array_column($events, 'id');
        $attendance = $this->attendanceTotals($ids);
        $me = $db->table('users')->select('id, name')->where('id', $userId)->get()->getRowArray();
        $members = [];
        if ($me) {
            $key = 'db-user-' . $me['id'];
            $members[$key] = ['id' => $key, 'name' => $me['name']];
        }
        foreach ($events as $event) {
            $event['id'] = (string) $event['id'];
            $event['attendance'] = $attendance[$event['id']];
            $event['startTimestamp'] = EventDiscovery::scheduledStart($event['date'], $event['startTime'])->getTimestamp();
            $event['startTime'] = substr($event['startTime'], 0, 5);
            $event['endTimestamp'] = EventDiscovery::scheduledEnd($event['date'], $event['endTime'])->getTimestamp();
            $event['endTime'] = substr($event['endTime'] ?? '', 0, 5);
            $event['archived'] = $event['archivedAt'] !== null;
            $event['reviewStatus'] = EventReview::state($event['reviewStatus'], $event['registrationStatus'], (bool) $event['approval_exempt']);
            unset($event['archivedAt'], $event['approval_exempt']);
            $event['reviewId'] = (string) $event['reviewId'];
            $event['approvedAt'] = EventReview::approvalTimestamp($event['reviewStatus'], $event['reviewedAt']);
            $event['hasApproval'] = EventReview::canPublish($event['reviewStatus']);
            $event['hasStarted'] = $event['startTimestamp'] <= time();
            $event['registrationCanOpen'] = ! $event['archived'] && ! $event['hasStarted'] && $event['hasApproval'];
            $owner = $event['createdByUserId'];
            if ($owner === 'db-user-' . $userId) {
                if ($event['id'] === $checkerEventId && $event['hasApproval'] && $event['hasStarted']) {
                    $state = array_replace($state, $this->roster($checkerEventId));
                }
                if ($event['reviewedAt'] !== null) {
                    $event['reviewedAt'] = str_replace(' ', 'T', $event['reviewedAt']) . 'Z';
                }
            } else {
                unset($event['reviewNote'], $event['reviewedAt'], $event['reviewerName'], $event['reviewId']);
            }
            $members[$owner] = ['id' => $owner, 'name' => $event['organizer']];
            $state['events'][] = $event;
        }
        if ($events) {
            $tasks = $db->table('event_tasks')->select('id, event_id AS eventId, requirement_id AS requirementId, title, description,
                due_date AS dueDate, budget_cents AS budgetCents, instructions, status, required_for_registration AS requiredForRegistration')
                ->whereIn('event_id', $ids)->orderBy('id')->get()->getResultArray();
            $assigned = [];
            if ($tasks) {
                $rows = UserModel::selectAssigneeProfiles($db->table('task_assignees a'))
                    ->select('a.task_id')->join('users u', 'u.id=a.user_id')
                    ->whereIn('a.task_id', array_column($tasks, 'id'))->orderBy('u.name')->get()->getResultArray();
                foreach ($rows as $row) {
                    $member = UserModel::assigneeProfile($row);
                    $members[$member['id']] = $member;
                    $assigned[$row['task_id']][] = $member['id'];
                }
            }
            foreach ($tasks as $task) {
                $task['id'] = (string) $task['id'];
                $task['eventId'] = (string) $task['eventId'];
                $task['requiredForRegistration'] = (bool) $task['requiredForRegistration'];
                $task['assigneeIds'] = $assigned[$task['id']] ?? [];
                $state['tasks'][] = $task;
            }
            $requirements = $db->table('event_requirements')->select('id, event_id AS eventId, catalog_id AS catalogId, name,
                description, cost_cents AS costCents, deadline, done')->whereIn('event_id', $ids)->orderBy('id')->get()->getResultArray();
            foreach ($requirements as $row) {
                $row['id'] = (string) $row['id'];
                $row['eventId'] = (string) $row['eventId'];
                $row['done'] = (bool) $row['done'];
                $state['requirements'][] = $row;
            }
        }
        $state['members'] = array_values($members);
        return $state;
    }
}
