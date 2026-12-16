<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BelongsToCampus
{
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
                $builder->where($table . '.role', '!=', User::ROLE_SUPER_ADMIN)
                    ->whereRaw('UPPER(COALESCE(' . $table . '.campus, ?)) = ?', ['QC', $userCampus]);
                return;
            }

            if (property_exists($model, 'campusScopeRelation') && is_string($model->campusScopeRelation)) {
                $builder->whereHas($model->campusScopeRelation, function (Builder $q) use ($userCampus): void {
                    $relTable = $q->getModel()->getTable();
                    $q->whereRaw('UPPER(COALESCE(' . $relTable . '.campus, ?)) = ?', ['QC', $userCampus]);
                });
                return;
            }

            $builder->whereRaw('UPPER(COALESCE(' . $table . '.campus, ?)) = ?', ['QC', $userCampus]);
        });

        static::creating(function (Model $model): void {
            if (app()->runningInConsole() || ! auth()->hasUser()) {
                return;
            }

            if (property_exists($model, 'campusScopeRelation')) {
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
