<?php

namespace Webwizardsusa\Tus\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Webwizardsusa\Tus\Enums\UploadStatus;
use Webwizardsusa\Tus\Facades\Tus;
use Webwizardsusa\Tus\Models\Upload;
use Webwizardsusa\Tus\Tests\Fixtures\User;
use Webwizardsusa\Tus\TusServiceProvider;

/**
 * Boots the package, and Filament and Livewire around it when they are installed: Filament is optional, and the CI
 * runs the suite without it too. The staging disk (`local`) is a fresh fake for every test. Registers the fixture
 * Upload Profiles: `documents` (plain text up to 1K, signed-in users only), `anything` (no limits) and `public`
 * (guests allowed, 30-minute TTL). Creates the uploads table, a `documents` table with file columns and a `users` table.
 */
abstract class TestCase extends BaseTestCase
{
    public static function hasFilament(): bool
    {
        return class_exists(FilamentServiceProvider::class);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        Tus::profile('documents')->maxSize('1K')->mimes(['text/plain']);
        Tus::profile('anything');
        Tus::profile('public')->allowGuests()->ttl(30);
    }

    /**
     * @param  Application  $app
     * @return array<class-string>
     */
    protected function getPackageProviders($app): array
    {
        $filament = static::hasFilament() ? [
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            LivewireServiceProvider::class,
            SupportServiceProvider::class,
            ActionsServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            SchemasServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
        ] : [];

        return [...$filament, TusServiceProvider::class];
    }

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('auth.providers.users.model', User::class);
    }

    protected function defineDatabaseMigrations(): void
    {
        (include __DIR__.'/../database/migrations/create_tus_uploads_table.php.stub')->up();

        Schema::create('documents', function (Blueprint $table): void {
            $table->id();
            $table->string('attachment')->nullable();
            $table->json('attachments')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });
    }

    protected function makeUser(): User
    {
        return User::query()->create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    }

    /**
     * An Upload with its staging file, Complete and owned by the given user unless the attributes say otherwise.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function makeUpload(User $owner, array $attributes = [], string $contents = 'hello world'): Upload
    {
        $upload = Upload::query()->create([
            'profile' => 'documents',
            'owner' => "user:{$owner->getKey()}",
            'length' => strlen($contents),
            'offset' => strlen($contents),
            'metadata' => ['filename' => 'notes.txt'],
            'status' => UploadStatus::Complete,
            'mime_type' => 'text/plain',
            'expires_at' => now()->addDay(),
            ...$attributes,
        ]);

        Storage::disk('local')->put($upload->stagingPath(), $contents);

        return $upload;
    }
}
