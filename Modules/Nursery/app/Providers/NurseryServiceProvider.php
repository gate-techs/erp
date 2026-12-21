<?php

namespace Modules\Nursery\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Nursery\Repositories\Contracts\NurseryBranchRepositoryInterface;
use Modules\Nursery\Repositories\Contracts\PackageRepositoryInterface;
use Modules\Nursery\Repositories\Contracts\NurseryRepositoryInterface;
use Modules\Nursery\Repositories\Contracts\SemesterFeeRepositoryInterface;
use Modules\Nursery\Repositories\Contracts\StudentSemesterFeeRepositoryInterface;
use Modules\Nursery\Repositories\NurseryBranchRepository;
use Modules\Nursery\Repositories\PackageRepository;
use Modules\Nursery\Repositories\NurseryRepository;
use Modules\Nursery\Repositories\SemesterFeeRepository;
use Modules\Nursery\Repositories\StudentSemesterFeeRepository;
use Nwidart\Modules\Support\ModuleServiceProvider;

class NurseryServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Nursery';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'nursery';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    //======================
    /**
     * Register services and interface bindings.
     */
    public function register(): void
    {
        parent::register();

        $this->app->bind(NurseryRepositoryInterface::class, NurseryRepository::class);
        $this->app->bind(NurseryBranchRepositoryInterface::class, NurseryBranchRepository::class);
        $this->app->bind(PackageRepositoryInterface::class, PackageRepository::class);
        $this->app->bind(SemesterFeeRepositoryInterface::class, SemesterFeeRepository::class);
        $this->app->bind(StudentSemesterFeeRepositoryInterface::class, StudentSemesterFeeRepository::class);
    }

    //======================
    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        parent::boot();

        $this->loadJsonTranslationsFrom(__DIR__ . '/../../lang');
    }
}
