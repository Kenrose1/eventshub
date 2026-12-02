<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;

/** Campus-wide registration and check-in counts for published events. */
class CampusAttendance
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function between(string $from, string $through, DateTimeImmutable $now, string $title = ''): array
    {
        // Archived events still contribute to historical attendance.
        $query = $this->db->table('events e')
            ->select('e.title, e.date, e.end_time')
            ->select('COUNT(r.id) AS registrations, COUNT(r.checked_in_at) AS check_ins', false)
            ->join('event_registrations r', 'r.event_id = e.id', 'left')
            ->whereIn('e.registration_status', ['open', 'closed'])
            ->where('e.date >=', $from)->where('e.date <=', $through);
        if ($title !== '') {
            $query->like('e.title', $title);
        }
        $events = $query
            ->groupBy(['e.id', 'e.title', 'e.date', 'e.end_time', 'e.start_time'])
            ->orderBy('e.date', 'DESC')->orderBy('e.start_time', 'DESC')->orderBy('e.id', 'DESC')
            ->get()->getResultArray();

        $completed = [];
        $scheduled = [];
        $registrations = 0;
        $checkIns = 0;
        foreach ($events as $event) {
            $event['registrations'] = (int) $event['registrations'];
            if (EventDiscovery::scheduledEnd($event['date'], $event['end_time']) > $now) {
                unset($event['check_ins']);
                $scheduled[] = $event;
                continue;
            }

            $event['check_ins'] = (int) $event['check_ins'];
            $completed[] = $event;
            $registrations += $event['registrations'];
            $checkIns += $event['check_ins'];
        }

        return [
            'completed' => $completed,
            'scheduled' => $scheduled,
            'registrations' => $registrations,
            'checkIns' => $checkIns,
        ];
    }
}
