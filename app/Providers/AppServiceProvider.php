<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\AcademicAssistance\Models\Quotation;
use App\Modules\AcademicAssistance\Models\RequestAttachment;
use App\Modules\AcademicAssistance\Models\ServiceDeliverable;
use App\Modules\AcademicAssistance\Models\ServiceRequest;
use App\Modules\AcademicAssistance\Policies\ServiceRequestPolicy;
use App\Modules\AcademicLibrary\Models\AcademicMaterial;
use App\Modules\AcademicLibrary\Policies\AcademicMaterialPolicy;
use App\Modules\CreativeStudio\Models\DesignAttachment;
use App\Modules\CreativeStudio\Models\DesignDeliverable;
use App\Modules\CreativeStudio\Models\DesignQuotation;
use App\Modules\CreativeStudio\Models\DesignRequest;
use App\Modules\CreativeStudio\Policies\DesignRequestPolicy;
use App\Modules\FoodMarketplace\Models\FoodItem;
use App\Modules\FoodMarketplace\Models\FoodOrder;
use App\Modules\FoodMarketplace\Policies\FoodItemPolicy;
use App\Modules\FoodMarketplace\Policies\FoodOrderPolicy;
use App\Modules\Payments\Contracts\PaymentGatewayInterface;
use App\Modules\Payments\Gateways\SandboxMobileMoneyGateway;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PaymentGatewayInterface::class, SandboxMobileMoneyGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(AcademicMaterial::class, AcademicMaterialPolicy::class);
        Gate::policy(ServiceRequest::class, ServiceRequestPolicy::class);
        Gate::policy(Quotation::class, ServiceRequestPolicy::class);
        Gate::policy(RequestAttachment::class, ServiceRequestPolicy::class);
        Gate::policy(ServiceDeliverable::class, ServiceRequestPolicy::class);
        Gate::policy(DesignRequest::class, DesignRequestPolicy::class);
        Gate::policy(DesignQuotation::class, DesignRequestPolicy::class);
        Gate::policy(DesignAttachment::class, DesignRequestPolicy::class);
        Gate::policy(DesignDeliverable::class, DesignRequestPolicy::class);
        Gate::policy(FoodItem::class, FoodItemPolicy::class);
        Gate::policy(FoodOrder::class, FoodOrderPolicy::class);

        foreach (glob(app_path('Modules/*/Database/Migrations'), GLOB_ONLYDIR) ?: [] as $migrationPath) {
            $this->loadMigrationsFrom($migrationPath);
        }

        foreach (glob(app_path('Modules/*/Routes/api.php')) ?: [] as $routeFile) {
            Route::middleware('api')
                ->prefix('api/v1')
                ->group($routeFile);
        }
    }
}
