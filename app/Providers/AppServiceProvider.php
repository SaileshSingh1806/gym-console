<?php

namespace App\Providers;

use App\Models\Setting;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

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
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class, function ($event) {
            if (!$event->user?->isMember() || !request()->hasSession()) return;
            $fingerprint = session()->pull('member_push_fingerprint');
            if ($fingerprint) {
                \App\Services\MemberAlerts::scoped('member_devices',$event->user->tenant_id,$event->user->id)
                    ->where('fingerprint',$fingerprint)->delete();
            }
        });

        foreach ([\App\Models\WorkoutPlan::class=>'workout', \App\Models\DietPlan::class=>'diet'] as $model=>$type) {
            $model::saved(function ($plan) use ($type) {
                if (!$plan->wasRecentlyCreated && !$plan->wasChanged('member_id')) return;
                \Illuminate\Support\Facades\DB::afterCommit(function () use ($plan,$type) {
                    try {
                        \App\Services\MemberAlerts::assigned($plan,$type);
                    } catch (\Throwable $e) {
                        report($e);
                    }
                });
            });
        }
        Blade::if('feature', function (string $featureCode) {
            $user = auth()->user();
            if (! $user) {
                return false;
            }

            return $user->hasFeature($featureCode);
        });

        Blade::if('hasanyfeature', function (array $featureCodes) {
            $user = auth()->user();
            if (! $user) {
                return false;
            }

            return $user->hasAnyFeature($featureCodes);
        });

        // Dynamically apply database-stored Mail / SMTP settings if present
        try {
            if (Schema::hasTable('settings')) {
                $mail = Setting::getAllGlobal([
                    'mail_mailer', 'mail_host', 'mail_port', 'mail_username',
                    'mail_password', 'mail_encryption', 'mail_from_address', 'mail_from_name',
                ]);
                $mailMailer = $mail['mail_mailer'] ?? null;
                if (! empty($mailMailer)) {
                    config(['mail.default' => $mailMailer]);
                }

                $mailHost = $mail['mail_host'] ?? null;
                if (! empty($mailHost)) {
                    config(['mail.mailers.smtp.host' => $mailHost]);
                }

                $mailPort = $mail['mail_port'] ?? null;
                if (! empty($mailPort)) {
                    config(['mail.mailers.smtp.port' => (int) $mailPort]);
                }

                $mailUsername = $mail['mail_username'] ?? null;
                if (! empty($mailUsername)) {
                    config(['mail.mailers.smtp.username' => $mailUsername]);
                }

                $mailPassword = $mail['mail_password'] ?? null;
                if (! empty($mailPassword)) {
                    config(['mail.mailers.smtp.password' => $mailPassword]);
                }

                $mailEncryption = $mail['mail_encryption'] ?? null;
                if (! empty($mailEncryption)) {
                    config(['mail.mailers.smtp.encryption' => $mailEncryption === 'none' ? null : $mailEncryption]);
                }

                $fromAddress = $mail['mail_from_address'] ?? null;
                if (! empty($fromAddress)) {
                    config(['mail.from.address' => $fromAddress]);
                }

                $fromName = $mail['mail_from_name'] ?? null;
                if (! empty($fromName)) {
                    config(['mail.from.name' => $fromName]);
                }
            }
        } catch (\Throwable) {
            // DB not ready or not migrated yet
        }

        try {
            $storageDirs = [
                storage_path('app/public/members/photos'),
                storage_path('app/public/members/documents'),
                storage_path('app/public/logos'),
                storage_path('app/public/trainers'),
                storage_path('app/public/signatures'),
                storage_path('app/public/uploads/branding'),
            ];
            foreach ($storageDirs as $dir) {
                if (! file_exists($dir)) {
                    @mkdir($dir, 0775, true);
                }
            }

            $publicStorageLink = public_path('storage');
            $storageTarget = storage_path('app/public');
            if (! file_exists($publicStorageLink) && function_exists('symlink')) {
                @symlink($storageTarget, $publicStorageLink);
            }
        } catch (\Throwable) {
            // Silently continue if host restricts symlink
        }

        View::composer('*', function ($view) {
            try {
                // All nested Blade views in this request share the same branding and theme.
                $user = auth()->user();
                $attributes = request()->attributes;
                $key = 'gymdesk.view.'.($user?->id ?? 'guest').'.'.($user?->tenant_id ?? 'none').'.'.$user?->role;
                if ($attributes->has($key)) {
                    $view->with($attributes->get($key));
                    return;
                }

                $platform = Schema::hasTable('settings') ? Setting::getAllGlobal() : [];

                if (empty($platform['logo_url']) || (str_starts_with((string) $platform['logo_url'], '/storage/') && ! file_exists(public_path(ltrim($platform['logo_url'], '/'))))) {
                    $platform['logo_url'] = asset('images/gymdeskhub_horizontal_dark.png');
                }
                $platform['logo_url_dark'] = asset('images/gymdeskhub_horizontal_dark.png');
                $platform['logo_url_light'] = asset('images/gymdeskhub_horizontal_light.png');
                $platform['logo_icon'] = asset('images/gymdeskhub_icon_dark.png');

                if (empty($platform['favicon_url']) || (str_starts_with((string) $platform['favicon_url'], '/storage/') && ! file_exists(public_path(ltrim($platform['favicon_url'], '/'))))) {
                    $platform['favicon_url'] = asset('favicon.png');
                }
                if (empty($platform['app_name'])) {
                    $platform['app_name'] = 'GymDeskHub';
                }


                $savedTheme = null;
                $themeKey = 'admin';

                if ($user) {
                    if ($user->isSuperAdmin()) {
                        $savedTheme = $platform['admin_theme_settings'] ?? null;
                        $themeKey = 'admin';
                    } elseif ($user->tenant_id) {
                        $savedTheme = Setting::get('theme_settings', null, $user->tenant_id);
                        $themeKey = 'gym_'.$user->tenant_id;
                    }
                }

                $data = [
                    'platformSettings' => $platform,
                    'savedThemeSettings' => $savedTheme,
                    'themeStorageKey' => $themeKey,
                ];
                $attributes->set($key, $data);
                $view->with($data);
            } catch (\Throwable $e) {
                $view->with('platformSettings', [
                    'app_name' => 'GymDeskHub',
                    'logo_url' => asset('images/logo.png'),
                    'favicon_url' => asset('favicon.ico'),
                ]);
                $view->with('savedThemeSettings', null);
                $view->with('themeStorageKey', 'admin');
            }
        });
    }
}
