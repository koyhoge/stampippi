<?php

namespace App\Providers;

use App\Contracts\StampImageStorageDriver;
use App\Models\Group;
use App\Models\RallyParticipation;
use App\Models\RallySeries;
use App\Models\StampLocation;
use App\Models\StampRally;
use App\Models\UserStamp;
use App\Services\AvatarStorageManager;
use App\Services\GuestSnapshotStore;
use App\Services\StampStorage\StampImageStorageManager;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(StampImageStorageManager::class, function () {
            return new StampImageStorageManager();
        });

        $this->app->singleton(AvatarStorageManager::class, function () {
            return new AvatarStorageManager();
        });

        $this->app->bind(StampImageStorageDriver::class, function ($app) {
            return $app->make(StampImageStorageManager::class)->driver();
        });
    }

    public function boot(): void
    {
        // Guest page snapshots (see ServeGuestSnapshot) are invalidated
        // whenever content a guest can see changes: rally/series/group/
        // venue edits from the manage screens, and also participations
        // and stamps, because the public rally page shows participant
        // counts and recent participants. Model hooks cover every write
        // path (forms, CSV import, copies) in one place. GuestSnapshotStore
        // swallows cache errors, so this can never break a save.
        $invalidateSnapshots = function () {
            app(GuestSnapshotStore::class)->forgetAll();
        };

        foreach ([StampRally::class, StampLocation::class, RallySeries::class, Group::class, RallyParticipation::class, UserStamp::class] as $model) {
            $model::saved($invalidateSnapshots);
            $model::deleted($invalidateSnapshots);
        }
    }
}
