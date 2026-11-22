<?php

namespace App\Providers;

use Illuminate\Support\Facades\Mail;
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
        if (config('mail.mailers.smtp.ca_file')) {
            Mail::extend('smtp-with-ca', function (array $config) {
                $transport = Mail::createSymfonyTransport(array_replace($config, ['transport' => 'smtp']));
                $stream = $transport->getStream();
                $options = $stream->getStreamOptions();
                $options['ssl']['cafile'] = $config['ca_file'];
                $stream->setStreamOptions($options);

                return $transport;
            });
        }
    }
}
