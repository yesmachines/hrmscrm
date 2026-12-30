<?php

namespace App\Providers;

use App\Models\BenefitRequest;
use App\Models\MonthlySalary;
use App\Models\Reward;
use App\Models\SalesCrm\PersonalAccessToken;
use App\Support\PasswordPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureSanctum();
        $this->configureMorphMap(); // Deduction recovery source
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): Password => PasswordPolicy::rule(app()->isProduction() ? 12 : 8));
    }

    protected function configureSanctum(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
    }
    /*
    * Configure the morph map for polymorphic relationships
    * Deduction recovery sources
    */
    protected function configureMorphMap(): void
    {
        Relation::morphMap([
            'salary' => MonthlySalary::class,
            'reward' => Reward::class,
            'benefits' => BenefitRequest::class,
        ]);
    }
}
