<?php

namespace Tests;

use Bexio\BexioServiceProvider;
use Bexio\Resources\Contacts\Contacts\Contact;
use Dotenv\Dotenv;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Spatie\LaravelData\LaravelDataServiceProvider;

abstract class TestCase extends BaseTestCase
{
    /** The disposable contact of the current test file, created by testContact(). */
    public static ?Contact $contact = null;

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();

        $contact = self::$contact;
        self::$contact = null;
        $contact?->delete();
    }

    /**
     * Get package providers.
     *
     * @param  \Illuminate\Foundation\Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            LaravelDataServiceProvider::class,
            BexioServiceProvider::class,
        ];
    }

    /**
     * Get package aliases.
     *
     * @param  \Illuminate\Foundation\Application  $app
     * @return array<string, class-string>
     */
    protected function getPackageAliases($app): array
    {
        return [
            'Bexio' => \Bexio\Facades\Bexio::class,
        ];
    }

    /**
     * Define environment setup.
     *
     * @param  \Illuminate\Foundation\Application  $app
     * @return void
     */
    protected function defineEnvironment($app): void
    {
        if (! isset($_ENV['BEXIO_ACCESS_TOKEN']) && ! isset($_ENV['TEST_API_KEY'])) {
            Dotenv::createUnsafeMutable(dirname(__DIR__))->safeLoad();
        }

        $app['config']->set('bexio.access_token', env('BEXIO_ACCESS_TOKEN') ?: env('TEST_API_KEY'));
    }
}
