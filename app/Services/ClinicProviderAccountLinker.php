<?php

namespace App\Services;

use App\Models\ClinicProvider;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ClinicProviderAccountLinker
{
    public function forUser(User $user, ?User $createdBy = null): ClinicProvider
    {
        return DB::transaction(function () use ($user, $createdBy): ClinicProvider {
            $existingProvider = ClinicProvider::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($existingProvider !== null) {
                return $existingProvider;
            }

            $matchingProviders = ClinicProvider::query()
                ->whereNull('user_id')
                ->where('name', $user->name)
                ->whereRaw('LOWER(provider_type) = ?', [$user->role])
                ->orderBy('id')
                ->limit(2)
                ->lockForUpdate()
                ->get();

            if ($matchingProviders->count() === 1) {
                $matchingProvider = $matchingProviders->sole();
                $matchingProvider->forceFill(['user_id' => $user->id])->save();

                return $matchingProvider->fresh();
            }

            return ClinicProvider::query()->create([
                'name' => $user->name,
                'provider_type' => $user->role,
                'is_active' => true,
                'created_by_user_id' => $createdBy?->id,
                'user_id' => $user->id,
            ]);
        });
    }
}
