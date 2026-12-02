<?php

namespace App\Controllers;

use App\Libraries\EventPlanningAssistant;
use App\Models\EventAssistantLimit;
use App\Models\EventReview;
use App\Models\EventWorkspace;
use App\Models\UserModel;
use DateTimeImmutable;
use DateTimeZone;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

class EventAssistant extends BaseController
{
    public function askAdmin(): ResponseInterface
    {
        $session = session();
        if (empty((new UserModel())->sessionProfile()['isAdmin'])) {
            return $this->reply(['error' => 'Campus Admin access is required.'], 403);
        }
        $body = $this->request->getBody() ?? '';
        $data = strlen($body) <= 65536 ? json_decode($body, true) : null;
        $question = is_string($data['question'] ?? null) ? trim($data['question']) : '';
        $limit = EventPlanningAssistant::MAX_QUESTION_LENGTH;
        if ($question === '' || mb_strlen($question) > $limit) {
            return $this->reply(['error' => "Enter a question of up to {$limit} characters."], 422);
        }
        $history = $data['history'] ?? [];
        if (! $this->validHistory($history)) {
            return $this->reply(['error' => 'Invalid chat history. Reload to start a new chat.'], 422);
        }
        if (! EventPlanningAssistant::isConfigured()) {
            return $this->reply(['error' => 'The Campus Admin assistant is not configured.'], 503);
        }
        try {
            $userId = (int) $session->get('accountId');
            if ($limited = $this->checkLimit($userId)) {
                return $limited;
            }
            $session->close();
            $now = new DateTimeImmutable('now', new DateTimeZone(config('App')->appTimezone));
            return $this->reply((new EventPlanningAssistant())->answerAdmin(
                $question, $history, $userId, $now, $data['analytics'] ?? null
            ));
        } catch (Throwable) {
            log_message('error', 'EventsHub could not answer a Campus Admin assistant question.');
            return $this->reply(['error' => 'The Campus Admin assistant is unavailable. Please try again.'], 503);
        }
    }

    private function validHistory(mixed $history): bool
    {
        if (! is_array($history) || ! array_is_list($history) || count($history) > EventPlanningAssistant::HISTORY_TURNS) {
            return false;
        }
        foreach ($history as $turn) {
            if (! is_array($turn) || count($turn) !== 2 || ! is_string($turn['question'] ?? null)
                || ! is_string($turn['reply'] ?? null) || mb_strlen($turn['question']) > EventPlanningAssistant::MAX_QUESTION_LENGTH
                || mb_strlen($turn['reply']) > EventPlanningAssistant::HISTORY_REPLY_LENGTH) {
                return false;
            }
        }
        return true;
    }

    public function ask(?string $eventId = null): ResponseInterface
    {
        $session = session();
        $userId = (int) $session->get('accountId');
        if (! $userId) {
            return $this->reply(['error' => 'Sign in to ask the assistant.'], 401);
        }

        $body = $this->request->getBody() ?? '';
        $data = strlen($body) <= 65536 ? json_decode($body, true) : null;
        $question = is_string($data['question'] ?? null) ? trim($data['question']) : '';
        $draftPlan = $eventId === null && ($data['draftPlan'] ?? null) === true;
        $limit = EventPlanningAssistant::MAX_QUESTION_LENGTH;
        if ($question === '' || mb_strlen($question) > $limit) {
            return $this->reply(['error' => "Enter a question of up to {$limit} characters."], 422);
        }
        $history = $data['history'] ?? [];
        if (! $this->validHistory($history)) {
            return $this->reply(['error' => 'Invalid chat history. Reload to start a new chat.'], 422);
        }

        $answers = [];
        $previous = null;
        $revision = '';
        if ($draftPlan) {
            $answers = $data['answers'] ?? [];
            $previous = $data['previous'] ?? null;
            $revision = $data['revision'] ?? '';
            if (! is_array($answers) || array_diff(array_keys($answers), ['venue', 'date', 'startTime', 'attendees', 'budgetText'])
                || array_filter($answers, static fn ($value) => ! is_string($value) || mb_strlen($value) > 255)
                || ! is_string($revision) || mb_strlen($revision) > $limit
                || ! $this->validPreviousDraft($previous, $answers !== [] || trim($revision) !== '')) {
                return $this->reply(['error' => 'Check the event answers or revision and try again.'], 422);
            }
        }
        try {
            $planning = null;
            if ($eventId !== null) {
                $planning = (new EventWorkspace())->planningRecords($eventId, $userId);
                if ($planning === null) {
                    return $this->reply(['error' => 'This event is not available to your account.'], 404);
                }
            }
            if (! EventPlanningAssistant::isConfigured()) {
                return $this->reply(['error' => $draftPlan ? 'AI planning is unavailable. You can continue manually.'
                    : 'AI questions are not set up yet. You can still use Quick answers.'], 503);
            }

            if ($limited = $this->checkLimit($userId, $draftPlan ? '' : ' Quick answers are still available.')) {
                return $limited;
            }

            // Persist the regenerated CSRF token and release the session before waiting for the provider.
            $session->close();
            $assistant = new EventPlanningAssistant();
            return $this->reply($draftPlan ? $assistant->draftPlan($question, $answers, $previous, $revision)
                : $assistant->answer($question, $planning, $history));
        } catch (Throwable) {
            // Provider errors can include the question, event facts, or API key.
            log_message('error', 'EventsHub could not answer an event assistant question.');
            return $this->reply(['error' => $draftPlan ? 'Could not prepare your draft. Try again or continue manually.'
                : 'The AI assistant is unavailable right now. Try again or use Quick answers.'], 503);
        }
    }

    public function checkPlan(string $eventId): ResponseInterface
    {
        $session = session();
        $userId = (int) $session->get('accountId');
        if (! $userId) {
            return $this->reply(['error' => 'Sign in to check your plan.'], 401);
        }

        try {
            $planning = (new EventWorkspace())->planCheckRecords($eventId, $userId);
            if ($planning === null) {
                return $this->reply(['error' => 'Only the event organizer can check this plan.'], 404);
            }
            if ($planning['requirements'] === []) {
                return $this->reply(['suggestions' => [], 'noRequirementsToReview' => true,
                    'checks' => EventWorkspace::planChecks($planning)]);
            }
            if (! EventPlanningAssistant::isConfigured()) {
                return $this->reply(['suggestions' => [], 'assistantUnavailable' => true,
                    'checks' => EventWorkspace::planChecks($planning)]);
            }
            if ($limited = $this->checkLimit($userId)) {
                return $limited;
            }

            $session->close();
            $suggestions = (new EventPlanningAssistant())->checkPlan($planning);
            return $this->reply(['suggestions' => $suggestions,
                'checks' => EventWorkspace::planChecks($planning, count($suggestions))]);
        } catch (\DomainException $error) {
            return $this->reply(['error' => $error->getMessage()], $error->getCode());
        } catch (Throwable) {
            log_message('error', 'EventsHub could not check an event plan.');
            return $this->reply(['error' => 'Could not check the plan. Try again or review tasks manually.'], 503);
        }
    }

    public function reviewSummary(string $reviewId): ResponseInterface
    {
        if (empty((new UserModel())->sessionProfile()['isAdmin'])) {
            return $this->reply(['error' => 'Review queue unavailable.'], 404);
        }
        $session = session();
        $userId = (int) $session->get('accountId');
        try {
            $review = (new EventReview(db_connect()))->queue($userId, $reviewId)[0] ?? null;
            if ($review === null) {
                return $this->reply(['error' => 'This proposal is no longer in your review queue.'], 404);
            }
            if (trim($review['description']) === '') {
                return $this->reply(['summary' => 'No description was submitted. Purpose, audience, and activities are not specified.']);
            }
            if (! EventPlanningAssistant::isConfigured()) {
                return $this->reply(['error' => 'AI summaries are unavailable. You can still read the full proposal.'], 503);
            }
            if ($limited = $this->checkLimit($userId)) {
                return $limited;
            }
            $session->close();
            $summary = (new EventPlanningAssistant())->summarizeProposal($review['title'], $review['description']);
            return $this->reply(['summary' => $summary]);
        } catch (Throwable) {
            log_message('error', 'Could not summarize a campus review proposal.');
            return $this->reply(['error' => 'Could not prepare a summary. Try again or read the full proposal.'], 503);
        }
    }

    private function checkLimit(int $userId, string $hint = ''): ?ResponseInterface
    {
        $limit = (new EventAssistantLimit())->reserve($userId);
        if ($limit === null) {
            return null;
        }
        $message = $limit['limit'] === 'day'
            ? 'You’ve reached today’s 30-request AI limit. Try again after midnight UTC.'
            : "You can make 3 AI requests per minute. Try again in {$limit['retryAfter']} seconds.";
        return $this->reply(['error' => $message . $hint] + $limit, 429)
            ->setHeader('Retry-After', (string) $limit['retryAfter']);
    }

    private function validPreviousDraft(mixed $draft, bool $updating): bool
    {
        if (! $updating) {
            return $draft === null;
        }
        if (! is_array($draft) || array_diff(array_keys($draft), ['event', 'tasks'])
            || ! is_array($draft['event'] ?? null) || ! is_array($draft['tasks'] ?? null)
            || ! array_is_list($draft['tasks']) || count($draft['tasks']) > 10) {
            return false;
        }
        $eventFields = ['title', 'description', 'category', 'venue', 'date', 'startTime', 'endTime', 'attendees', 'budgetText'];
        if (array_diff(array_keys($draft['event']), $eventFields)
            || array_filter($draft['event'], static fn ($value) => ! is_string($value) || mb_strlen($value) > 5000)) {
            return false;
        }
        foreach ($draft['tasks'] as $task) {
            if (! is_array($task)) {
                return false;
            }
            $cost = $task['estimateCents'] ?? null;
            unset($task['estimateCents']);
            if (($cost !== null && ! is_int($cost))
                || array_diff(array_keys($task), ['title', 'instructions', 'requirement', 'requirementDescription', 'catalogId', 'deadline'])
                || array_filter($task, static fn ($value) => ! is_string($value) || mb_strlen($value) > 500)) {
                return false;
            }
        }
        return true;
    }

    private function reply(array $data, int $status = 200): ResponseInterface
    {
        return $this->response->noCache()->setStatusCode($status)->setJSON($data + ['csrf' => csrf_hash()]);
    }
}
