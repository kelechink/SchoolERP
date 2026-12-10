<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Assistant\Llm\AssistantModel;
use App\Services\Assistant\Llm\ModelChain;
use App\Services\Assistant\SchoolAssistant;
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

        // The AI for staff and parent features: each configured provider in
        // turn (Gemini, Grok, Claude by default), then built-in answers.
        $this->app->bind(AssistantModel::class, fn () => ModelChain::general());
        // The parent chat sees real names and balances: never send it to a provider that trains on inputs.
        $this->app->when(SchoolAssistant::class)->needs(AssistantModel::class)
            // A model put in place on purpose (tests, a fixed instance) still wins.
            ->give(fn ($app) => $app->isShared(AssistantModel::class) ? $app->make(AssistantModel::class) : ModelChain::private());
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
