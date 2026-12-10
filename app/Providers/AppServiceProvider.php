<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Assistant\Llm\AssistantModel;
use App\Services\Assistant\Llm\ClaudeModel;
use App\Services\Assistant\Llm\OfflineModel;
use App\Services\Fees\Balance;
use App\Services\Messaging\Channels\LogChannel;
use App\Services\Messaging\Channels\TermiiSmsChannel;
use App\Services\Messaging\Channels\WhatsAppCloudChannel;
use App\Services\Platform\Catalogue;
use App\Services\Results\ReportCardData;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Message channels, chosen by config so local and test runs never send.
        $this->app->bind('figureedu.channel.whatsapp', fn () => config('figureedu.messaging.whatsapp') === 'cloud'
            ? new WhatsAppCloudChannel : new LogChannel('whatsapp'));
        $this->app->bind('figureedu.channel.sms', fn () => config('figureedu.messaging.sms') === 'termii'
            ? new TermiiSmsChannel : new LogChannel('sms'));
        $this->app->singleton(CurrentSchool::class);

        // The school assistant's model: Claude when a key is set, built-in answers otherwise.
        $this->app->bind(AssistantModel::class, fn () => config('services.anthropic.key')
            ? new ClaudeModel(config('services.anthropic')) : new OfflineModel);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Plan prices, module tiers and allowances edited in the back office.
        Catalogue::load();

        // Report cards show the outstanding fee balance.
        ReportCardData::$balanceResolver = fn ($student) => Balance::forStudent($student);

        // N+1 queries are reported in the log rather than breaking the page.
        Model::handleLazyLoadingViolationUsing(function ($model, string $relation) {
            logger()->warning('Lazy loading '.$relation.' on '.$model::class);
        });

        // Minimum 10 characters; checked against breached-password lists in
        // production (needs outbound access to the HIBP range API).
        Password::defaults(function () {
            $rule = Password::min(10);

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });

        // Password links must open on the user's own school host.
        ResetPassword::createUrlUsing(function (User $user, string $token) {
            $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';
            $host = $user->school_id === null
                ? config('figureedu.admin_subdomain').'.'.config('figureedu.domain')
                : $user->school->platformHost();

            return $scheme.'://'.$host.'/reset-password/'.$token.'?email='.urlencode($user->email);
        });
    }
}
