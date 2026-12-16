<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

trait BelongsToCampus
{
    protected static array $campusColumnCache = [];

    protected static function tableHasCampusColumn(string $table): bool
    {
        if (! array_key_exists($table, static::$campusColumnCache)) {
            static::$campusColumnCache[$table] = Schema::hasColumn($table, 'campus');
        }

        return static::$campusColumnCache[$table];
    }

    public static function bootBelongsToCampus(): void
    {
        static::addGlobalScope('campus_isolation', function (Builder $builder): void {
            if (app()->runningInConsole() || ! auth()->hasUser()) {
                return;
            }

            $authUser = auth()->user();
            if (! $authUser instanceof User) {
                return;
            }

            if ($authUser->role === User::ROLE_STUDENT || $authUser->role === User::ROLE_SUPER_ADMIN) {
                return;
            }

            $userCampus = strtoupper(trim((string) ($authUser->campus ?? '')));
            if ($userCampus === '' || $userCampus === 'ALL') {
                return;
            }

            $model = $builder->getModel();
            $table = $model->getTable();

            if ($model instanceof User) {
                $builder->where($table . '.role', '!=', User::ROLE_SUPER_ADMIN);
                if (static::tableHasCampusColumn($table)) {
                    $builder->whereRaw('UPPER(COALESCE(' . $table . '.campus, ?)) = ?', ['QC', $userCampus]);
                }
                return;
            }

            if (property_exists($model, 'campusScopeRelation') && is_string($model->campusScopeRelation)) {
                $builder->whereHas($model->campusScopeRelation, function (Builder $q) use ($userCampus): void {
                    $relTable = $q->getModel()->getTable();
                    if (static::tableHasCampusColumn($relTable)) {
                        $q->whereRaw('UPPER(COALESCE(' . $relTable . '.campus, ?)) = ?', ['QC', $userCampus]);
                    }
                });
                return;
            }

            if (static::tableHasCampusColumn($table)) {
                $builder->whereRaw('UPPER(COALESCE(' . $table . '.campus, ?)) = ?', ['QC', $userCampus]);
            }
        });

        static::creating(function (Model $model): void {
            if (app()->runningInConsole() || ! auth()->hasUser()) {
                return;
            }

            if (property_exists($model, 'campusScopeRelation')) {
                return;
            }

            $table = $model->getTable();
            if (! static::tableHasCampusColumn($table)) {
                return;
            }

            $authUser = auth()->user();
            $userCampus = strtoupper(trim((string) ($authUser?->campus ?? '')));

            if ($userCampus !== '' && $userCampus !== 'ALL' && empty($model->getAttribute('campus'))) {
                $model->setAttribute('campus', $userCampus);
            }
        });
    }
}
