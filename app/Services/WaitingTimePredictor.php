<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\CheckIn;
use App\Support\ClinicTime;
use Illuminate\Support\Carbon;

class WaitingTimePredictor
{
    private const MINIMUM_TRAINING_SAMPLES = 8;

    private const MINIMUM_HOLDOUT_SAMPLES = 10;

    private const TRAINING_WINDOW_DAYS = 365;

    private ?array $modelState = null;

    /**
     * @return array{appointments_due_at_registration: int, consultations_in_progress_at_registration: int}
     */
    public function registrationFeatures(Carbon $registeredAt, string $checkInDate): array
    {
        return [
            'appointments_due_at_registration' => min(65535, ClinicTime::whereBusinessDate(
                Appointment::query(),
                'scheduled_at',
                $checkInDate,
            )
                ->where('scheduled_at', '<=', ClinicTime::formatAppointment($registeredAt, 'Y-m-d H:i:s'))
                ->whereIn('status', ['pending', 'scheduled'])
                ->count()),
            'consultations_in_progress_at_registration' => min(65535, ClinicTime::whereBusinessDate(
                CheckIn::query(),
                'check_in_date',
                $checkInDate,
            )
                ->where('status', 'in_consultation')
                ->count()),
        ];
    }

    /**
     * @return array{
     *   wait_minutes: int,
     *   is_trained: bool,
     *   model_name: string,
     *   training_samples: int,
     *   minimum_training_samples: int,
     *   holdout_mae_minutes: ?float,
     *   holdout_samples: int,
     *   source: string
     * }
     */
    public function predictWait(int $queuePosition, int $appointmentsDue, int $consultationsInProgress): array
    {
        $state = $this->modelState();
        $features = [1.0, max(0, $queuePosition), max(0, $appointmentsDue), max(0, $consultationsInProgress)];
        $source = 'initial_baseline';

        if ($state['coefficients'] !== null) {
            $waitMinutes = max(0, $this->dotProduct($state['coefficients'], $features));
            $source = 'linear_regression';
        } else {
            $queueWorkload = max(0, $queuePosition - 1) + max(0, $appointmentsDue) + max(0, $consultationsInProgress);
            $waitMinutes = $queueWorkload * 15;
        }

        return [
            'wait_minutes' => (int) round($waitMinutes),
            'is_trained' => $state['coefficients'] !== null,
            'model_name' => 'Multiple linear regression',
            'training_samples' => $state['training_samples'],
            'minimum_training_samples' => self::MINIMUM_TRAINING_SAMPLES,
            'holdout_mae_minutes' => $state['holdout_mae_minutes'],
            'holdout_samples' => $state['holdout_samples'],
            'source' => $source,
        ];
    }

    /**
     * @return array{
     *   wait_minutes: int,
     *   is_trained: bool,
     *   model_name: string,
     *   training_samples: int,
     *   minimum_training_samples: int,
     *   holdout_mae_minutes: ?float,
     *   holdout_samples: int,
     *   source: string
     * }
     */
    public function estimateRemainingWait(CheckIn $checkIn): array
    {
        $prediction = $this->predictWait(
            (int) $checkIn->queue_number,
            (int) $checkIn->appointments_due_at_registration,
            (int) $checkIn->consultations_in_progress_at_registration,
        );

        if ($checkIn->called_at !== null) {
            $prediction['wait_minutes'] = 0;

            return $prediction;
        }

        if ($checkIn->queue_registered_at !== null) {
            $queueStartedAt = $checkIn->requested_at !== null
                && $checkIn->requested_at->greaterThan($checkIn->queue_registered_at)
                    ? $checkIn->requested_at
                    : $checkIn->queue_registered_at;
            $elapsedSeconds = now()->getTimestamp() - $queueStartedAt->getTimestamp();
            $elapsedMinutes = $elapsedSeconds > 0 ? (int) floor($elapsedSeconds / 60) : 0;
            $prediction['wait_minutes'] = max(0, $prediction['wait_minutes'] - $elapsedMinutes);
        }

        return $prediction;
    }

    public function peopleAhead(CheckIn $checkIn): int
    {
        if ($checkIn->queue_number === null || $checkIn->check_in_date === null) {
            return 0;
        }

        return ClinicTime::whereBusinessDate(
            CheckIn::query(),
            'check_in_date',
            $checkIn->check_in_date->toDateString(),
        )
            ->where('queue_number', '<', $checkIn->queue_number)
            ->whereIn('status', ['registered', 'in_consultation'])
            ->count();
    }

    /**
     * @return array{
     *   is_trained: bool,
     *   model_name: string,
     *   training_samples: int,
     *   minimum_training_samples: int,
     *   minimum_holdout_samples: int,
     *   holdout_mae_minutes: ?float,
     *   holdout_samples: int
     * }
     */
    public function modelSummary(): array
    {
        $state = $this->modelState();

        return [
            'is_trained' => $state['coefficients'] !== null,
            'model_name' => 'Multiple linear regression',
            'training_samples' => $state['training_samples'],
            'minimum_training_samples' => self::MINIMUM_TRAINING_SAMPLES,
            'minimum_holdout_samples' => self::MINIMUM_HOLDOUT_SAMPLES,
            'holdout_mae_minutes' => $state['holdout_mae_minutes'],
            'holdout_samples' => $state['holdout_samples'],
        ];
    }

    /**
     * @return array{
     *   coefficients: ?array<int, float>,
     *   training_samples: int,
     *   holdout_mae_minutes: ?float,
     *   holdout_samples: int
     * }
     */
    private function modelState(): array
    {
        if ($this->modelState !== null) {
            return $this->modelState;
        }

        $samples = CheckIn::query()
            ->whereNotNull('queue_registered_at')
            ->whereNotNull('called_at')
            ->whereNotNull('queue_number')
            ->where('queue_number', '>', 0)
            ->whereDate('check_in_date', '>=', ClinicTime::today()->subDays(self::TRAINING_WINDOW_DAYS)->toDateString())
            ->orderByDesc('called_at')
            ->orderByDesc('id')
            ->limit(2000)
            ->get([
                'queue_number',
                'appointments_due_at_registration',
                'consultations_in_progress_at_registration',
                'queue_registered_at',
                'called_at',
            ])
            ->sortBy('called_at')
            ->values()
            ->map(function (CheckIn $checkIn): ?array {
                $waitSeconds = $checkIn->called_at->getTimestamp() - $checkIn->queue_registered_at->getTimestamp();

                if ($waitSeconds < 0 || $waitSeconds > 86400) {
                    return null;
                }

                return [
                    'features' => [
                        1.0,
                        (float) $checkIn->queue_number,
                        (float) $checkIn->appointments_due_at_registration,
                        (float) $checkIn->consultations_in_progress_at_registration,
                    ],
                    'target' => $waitSeconds / 60,
                ];
            })
            ->filter()
            ->values()
            ->all();

        $trainingCount = count($samples);
        $holdoutMae = null;
        $holdoutCount = 0;
        $coefficients = null;

        if ($trainingCount >= self::MINIMUM_TRAINING_SAMPLES) {
            $coefficients = $this->fit($samples);
        }

        if ($trainingCount >= self::MINIMUM_HOLDOUT_SAMPLES) {
            $holdoutCount = max(2, (int) ceil($trainingCount * 0.2));
            $trainingSamples = array_slice($samples, 0, $trainingCount - $holdoutCount);
            $holdoutSamples = array_slice($samples, -$holdoutCount);
            $holdoutCoefficients = $this->fit($trainingSamples);

            if ($holdoutCoefficients !== null) {
                $absoluteErrors = array_map(
                    fn (array $sample): float => abs(
                        $sample['target'] - max(0, $this->dotProduct($holdoutCoefficients, $sample['features'])),
                    ),
                    $holdoutSamples,
                );
                $holdoutMae = round(array_sum($absoluteErrors) / count($absoluteErrors), 1);
            } else {
                $holdoutCount = 0;
            }
        }

        return $this->modelState = [
            'coefficients' => $coefficients,
            'training_samples' => $trainingCount,
            'holdout_mae_minutes' => $holdoutMae,
            'holdout_samples' => $holdoutCount,
        ];
    }

    /**
     * @param  array<int, array{features: array<int, float>, target: float}>  $samples
     * @return ?array<int, float>
     */
    private function fit(array $samples): ?array
    {
        $featureCount = 4;
        $matrix = array_fill(0, $featureCount, array_fill(0, $featureCount, 0.0));
        $target = array_fill(0, $featureCount, 0.0);

        foreach ($samples as $sample) {
            foreach ($sample['features'] as $row => $rowValue) {
                $target[$row] += $rowValue * $sample['target'];

                foreach ($sample['features'] as $column => $columnValue) {
                    $matrix[$row][$column] += $rowValue * $columnValue;
                }
            }
        }

        for ($index = 1; $index < $featureCount; $index++) {
            $matrix[$index][$index] += 0.000001;
        }

        return $this->solve($matrix, $target);
    }

    /**
     * @param  array<int, array<int, float>>  $matrix
     * @param  array<int, float>  $target
     * @return ?array<int, float>
     */
    private function solve(array $matrix, array $target): ?array
    {
        $size = count($target);

        for ($pivot = 0; $pivot < $size; $pivot++) {
            $pivotRow = $pivot;

            for ($row = $pivot + 1; $row < $size; $row++) {
                if (abs($matrix[$row][$pivot]) > abs($matrix[$pivotRow][$pivot])) {
                    $pivotRow = $row;
                }
            }

            if (abs($matrix[$pivotRow][$pivot]) < 1.0e-12) {
                return null;
            }

            [$matrix[$pivot], $matrix[$pivotRow]] = [$matrix[$pivotRow], $matrix[$pivot]];
            [$target[$pivot], $target[$pivotRow]] = [$target[$pivotRow], $target[$pivot]];
            $pivotValue = $matrix[$pivot][$pivot];

            for ($column = $pivot; $column < $size; $column++) {
                $matrix[$pivot][$column] /= $pivotValue;
            }
            $target[$pivot] /= $pivotValue;

            for ($row = 0; $row < $size; $row++) {
                if ($row === $pivot) {
                    continue;
                }

                $factor = $matrix[$row][$pivot];

                for ($column = $pivot; $column < $size; $column++) {
                    $matrix[$row][$column] -= $factor * $matrix[$pivot][$column];
                }
                $target[$row] -= $factor * $target[$pivot];
            }
        }

        return $target;
    }

    /**
     * @param  array<int, float>  $coefficients
     * @param  array<int, float>  $features
     */
    private function dotProduct(array $coefficients, array $features): float
    {
        $prediction = 0.0;

        foreach ($coefficients as $index => $coefficient) {
            $prediction += $coefficient * $features[$index];
        }

        return $prediction;
    }
}
