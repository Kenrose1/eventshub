<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;
use DomainException;
use RuntimeException;
use Throwable;

/** Organizer-hidden event records retained for campus reports until a reviewer purges one event. */
class RemovedEventHistory
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function page(int $page, int $perPage = 25, string $search = '', ?array $removedBetween = null): array
    {
        $query = $this->db->table('events e')->join('users u', 'u.id=e.organizer_id')
            ->where('e.removed_at IS NOT NULL', null, false);
        if ($search !== '') {
            $query->groupStart()->like('e.title', $search)->orLike('e.venue', $search)
                ->orLike('u.name', $search)->groupEnd();
        }
        if ($removedBetween !== null) {
            $query->where('e.removed_at >=', $removedBetween['from'])->where('e.removed_at <=', $removedBetween['through']);
        }
        $total = (clone $query)->countAllResults();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $events = $query
            ->select('e.id, e.title, e.date, e.venue, e.removed_at, u.name AS organizer')
            ->select('COUNT(r.id) AS registrations, COUNT(r.checked_in_at) AS check_ins', false)
            ->join('event_registrations r', 'r.event_id=e.id', 'left')
            ->groupBy(['e.id', 'e.title', 'e.date', 'e.venue', 'e.removed_at', 'u.name'])
            ->orderBy('e.removed_at', 'DESC')->orderBy('e.id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return compact('events', 'total', 'page', 'pages');
    }

    public function purge(string $eventId, string $expectedTitle, int $reviewerId): void
    {
        $this->db->transException(true)->transBegin();
        try {
            $reviewer = $this->db->query('SELECT is_admin, email_verified_at FROM users WHERE id=? FOR UPDATE', [$reviewerId])
                ->getRowArray();
            if (empty($reviewer['is_admin']) || empty($reviewer['email_verified_at'])) {
                throw new DomainException('Only a verified campus administrator can delete event history.', 403);
            }

            $event = $this->db->query(
                'SELECT title, archived_at, removed_at FROM events WHERE id=? FOR UPDATE',
                [$eventId]
            )->getRowArray();
            if (! $event || $event['archived_at'] === null || $event['removed_at'] === null || $event['title'] !== $expectedTitle) {
                throw new DomainException('This event is no longer available for permanent deletion. Refresh the list.', 409);
            }
            $reviewIds = array_column($this->db->table('event_reviews')->select('id')
                ->where('event_id', $eventId)->get()->getResultArray(), 'id');
            $notifications = $this->db->table('notifications')
                ->groupStart()->where('path', "events/{$eventId}")
                ->orLike('path', "events/{$eventId}/", 'after');
            if ($reviewIds !== []) {
                $notifications->orWhereIn('path', array_map(
                    static fn ($reviewId): string => "admin/reviews#review-{$reviewId}",
                    $reviewIds
                ));
            }
            $notifications->groupEnd()->delete();
            // Registration/check-in, task, assignment, requirement and review rows cascade with the event.
            $this->db->table('events')->where('id', $eventId)
                ->where('removed_at IS NOT NULL', null, false)->delete();
            if ($this->db->affectedRows() !== 1 || ! $this->db->transStatus() || ! $this->db->transCommit()) {
                throw new RuntimeException('Could not delete the event history.');
            }
        } catch (Throwable $error) {
            $this->db->transRollback();
            throw $error;
        }
    }
}
