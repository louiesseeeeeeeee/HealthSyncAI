<?php

namespace App\Services;

class WorkflowIntentClassifier
{
    /**
     * @var array<string, list<string>>
     */
    private const EXAMPLES = [
        'check_ins' => [
            'review patient check in requests',
            'verify a qr check in',
            'see new patient intake forms',
            'approve a submitted check in',
            'where are patient check ins reviewed',
        ],
        'appointments_queue' => [
            'schedule an appointment',
            'find upcoming appointments and queue',
            'manage bookings and the queue',
            'monitor the waiting line',
            'check the patient wait time',
            'see upcoming visits',
            'who is scheduled between 12 pm and 1 pm',
            'show appointments scheduled from noon to one',
            'who has an appointment at a specific time',
        ],
        'prescriptions' => [
            'open prescription records',
            'find prescriptions',
            'manage patient medication',
            'review a prescription',
            'see prescribed medicines',
            'create a medication order',
        ],
        'patient_records' => [
            'find a patient record',
            'search patient charts',
            'register a patient',
            'view patient profile details',
            'look up a patient history',
        ],
        'clinic_overview' => [
            'open the clinic dashboard',
            'see an overview of clinic activity',
            'show dashboard totals',
            'view clinic summary',
        ],
        'workspace_navigation' => [
            'help me navigate the workspace',
            'where can i find the workspace navigation',
            'show me the workspace menu',
            'where are the sidebar links',
            'how do i get around this workspace',
            'what sections are in my workspace',
        ],
        'identity_management' => [
            'open student and employee identities',
            'manage student identity records',
            'review employee identities',
            'where can i verify a student id',
        ],
        'system_monitoring' => [
            'open system monitoring',
            'view system health and activity',
            'where can i monitor the system',
        ],
        'security_center' => [
            'open the security center',
            'review security events',
            'where are security controls',
        ],
        'profile' => [
            'open my profile',
            'where can i edit my account profile',
            'change my profile information',
        ],
        'assigned_consultations' => [
            'open assigned consultations',
            'where are my consultations',
            'view my assigned patient consultations',
        ],
        'admin_accounts' => [
            'approve a staff application',
            'manage user accounts',
            'review access requests',
            'edit a clinic staff account',
            'verify student school ids',
        ],
    ];

    /**
     * @var list<string>
     */
    private const STOP_WORDS = [
        'a', 'an', 'and', 'are', 'can', 'do', 'for', 'help', 'how', 'i', 'in', 'is',
        'me', 'my', 'of', 'please', 'the', 'to', 'where', 'with', 'you',
    ];

    public function classify(string $question): ?string
    {
        if (preg_match('/\b(workspace navigation|workspace menu|sidebar links|navigate (?:my|the|this) workspace|navigate around (?:my|the|this) workspace)\b/i', $question)) {
            return 'workspace_navigation';
        }

        $tokens = $this->tokens($question);

        if ($tokens === []) {
            return null;
        }

        $wordCounts = [];
        $tokenTotals = [];
        $vocabulary = [];
        $documentCount = 0;

        foreach (self::EXAMPLES as $intent => $examples) {
            $wordCounts[$intent] = [];
            $tokenTotals[$intent] = 0;
            $documentCount += count($examples);

            foreach ($examples as $example) {
                foreach ($this->tokens($example) as $token) {
                    $wordCounts[$intent][$token] = ($wordCounts[$intent][$token] ?? 0) + 1;
                    $tokenTotals[$intent]++;
                    $vocabulary[$token] = true;
                }
            }
        }

        $vocabularySize = count($vocabulary);
        $scores = [];

        foreach (self::EXAMPLES as $intent => $examples) {
            $score = log(count($examples) / $documentCount);

            foreach ($tokens as $token) {
                $score += log(
                    (($wordCounts[$intent][$token] ?? 0) + 1)
                    / ($tokenTotals[$intent] + $vocabularySize),
                );
            }

            $scores[$intent] = $score;
        }

        arsort($scores);
        $intents = array_keys($scores);
        $bestIntent = $intents[0];
        $secondIntent = $intents[1] ?? null;

        if ($secondIntent !== null && ($scores[$bestIntent] - $scores[$secondIntent]) < 0.35) {
            return null;
        }

        return $bestIntent;
    }

    /**
     * @return list<string>
     */
    private function tokens(string $text): array
    {
        $tokens = preg_split('/[^a-z0-9]+/', strtolower($text)) ?: [];

        return array_values(array_filter(array_map(function (string $token): string {
            if (strlen($token) > 4 && str_ends_with($token, 'ies')) {
                return substr($token, 0, -3).'y';
            }

            if (strlen($token) > 3 && str_ends_with($token, 's') && ! str_ends_with($token, 'ss')) {
                return substr($token, 0, -1);
            }

            return $token;
        }, $tokens), fn (string $token): bool => $token !== '' && ! in_array($token, self::STOP_WORDS, true)));
    }
}
