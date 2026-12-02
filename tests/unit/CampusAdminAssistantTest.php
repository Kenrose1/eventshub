<?php

use App\Libraries\EventPlanningAssistant;
use CodeIgniter\HTTP\CURLRequest;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;

final class CampusAdminAssistantTest extends CIUnitTestCase
{
    private function response(array $data): ResponseInterface
    {
        $response = $this->createStub(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(200);
        $response->method('getBody')->willReturn(json_encode([
            'status' => 'completed',
            'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [[
                'type' => 'output_text', 'text' => json_encode($data),
            ]]]],
        ]));
        return $response;
    }

    public function testCebuanoAttendanceQuestionWithoutDatesGetsAClarification(): void
    {
        $http = $this->createMock(CURLRequest::class);
        $http->expects($this->once())->method('post')->willReturn($this->response([
            'language' => 'ceb-PH', 'sections' => ['analytics'], 'dateMentioned' => false,
            'from' => '', 'through' => '', 'search' => '',
        ]));
        Services::injectMock('curlrequest', $http);
        $answer = (new EventPlanningAssistant())->answerAdmin('Pila ang nag-check in?', [], 1,
            new DateTimeImmutable('2026-12-03', new DateTimeZone('Asia/Manila')), null);

        $this->assertSame('Unsang mga petsa ang gusto nimong tan-awon?', $answer['answer']);
        $this->assertSame([], $answer['sources']);
    }

    public function testRequestedAttendanceDatesOverrideAnalyticsDatesAndUsePanelTotals(): void
    {
        $db = db_connect();
        if ($db->DBDriver !== 'SQLite3') {
            $this->markTestSkipped('This test uses temporary SQLite tables.');
        }
        $events = $db->protectIdentifiers('events', true);
        $registrations = $db->protectIdentifiers('event_registrations', true);
        $db->query("CREATE TEMPORARY TABLE {$events} (
            id INTEGER PRIMARY KEY, title TEXT, date TEXT, start_time TEXT, end_time TEXT, registration_status TEXT
        )");
        $db->query("CREATE TEMPORARY TABLE {$registrations} (id INTEGER PRIMARY KEY, event_id INTEGER, checked_in_at TEXT)");
        try {
            $db->table('events')->insertBatch([
                ['id' => 1, 'title' => 'Campus fair', 'date' => '2026-11-24', 'start_time' => '08:00:00',
                    'end_time' => '10:00:00', 'registration_status' => 'closed'],
                ['id' => 2, 'title' => 'Workshop', 'date' => '2026-12-01', 'start_time' => '08:00:00',
                    'end_time' => '10:00:00', 'registration_status' => 'closed'],
            ]);
            $db->table('event_registrations')->insertBatch([
                ['event_id' => 1, 'checked_in_at' => '2026-11-24 09:00:00'],
                ['event_id' => 1, 'checked_in_at' => null],
                ['event_id' => 2, 'checked_in_at' => '2026-12-01 09:00:00'],
            ]);
            $http = $this->createMock(CURLRequest::class);
            $http->expects($this->exactly(2))->method('post')->willReturnCallback(function (string $url, array $options) {
                if ($options['json']['text']['format']['name'] === 'campus_admin_request') {
                    return $this->response([
                        'language' => 'en-PH', 'sections' => ['analytics'], 'dateMentioned' => true,
                        'from' => '2026-11-23', 'through' => '2026-11-29', 'search' => '',
                    ]);
                }
                $report = json_decode($options['json']['input'], true)['records']['analytics'];
                $this->assertSame(1, $report['checkIns']);
                $this->assertSame(2, $report['registrations']);
                $this->assertSame('Campus fair', $report['completed']['rows'][0]['title']);
                $this->assertStringNotContainsString('checked_in_at', $options['json']['input']);
                return $this->response(['answer' => 'There was 1 check-in.']);
            });
            Services::injectMock('curlrequest', $http);
            $answer = (new EventPlanningAssistant())->answerAdmin('How many check-ins last week?', [], 1,
                new DateTimeImmutable('2026-12-03', new DateTimeZone('Asia/Manila')),
                ['from' => '2026-12-01', 'through' => '2026-12-03']);

            $this->assertSame(['from' => '2026-11-23', 'through' => '2026-11-29'], $answer['attendanceRange']);
            $this->assertStringContainsString('from=2026-11-23&through=2026-11-29', $answer['sources'][0]['url']);
        } finally {
            $db->query("DROP TABLE temp.{$registrations}");
            $db->query("DROP TABLE temp.{$events}");
        }
    }
}
