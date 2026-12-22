<?php

namespace Tests;

use App\Kayttaja;
use App\Library\String\MipJson;
use App\User;
use App\Utils;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use ReflectionClass;
use ReflectionProperty;

// Runs against mip_test; each test is rolled back. Never call routes that reach outside services (GeoServer, mail, raportti, prikka, Kyppi).
abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;
    use DatabaseTransactions;

    protected const TEST_DATABASE = 'mip_test';
    protected const TEST_PASSWORD = 'Testi-Salasana-123!';
    protected const UPLOAD_DIR = 'framework/testing/mip_uploads';

    private $originalImageUploadEnv;
    private $imageUploadEnvCaptured = false;

    protected function setUp(): void
    {
        $this->originalImageUploadEnv = getenv('IMAGE_UPLOAD_PATH');
        $this->imageUploadEnvCaptured = true;

        parent::setUp();

        $database = DB::connection()->getDatabaseName();
        if ($database !== self::TEST_DATABASE) {
            $this->fail("Tests must run against '" . self::TEST_DATABASE . "', not '$database'. Check phpunit.xml and clear the config cache.");
        }

        Mail::fake();
        Http::fake();

        $imageDir = self::UPLOAD_DIR . '/kuvat/';
        config([
            'app.image_upload_path' => $imageDir,
            'app.attachment_upload_path' => self::UPLOAD_DIR . '/tiedostot/',
        ]);
        putenv('IMAGE_UPLOAD_PATH=' . $imageDir);
    }

    protected function tearDown(): void
    {
        if ($this->app) {
            File::deleteDirectory(storage_path(self::UPLOAD_DIR));
        }
        if ($this->imageUploadEnvCaptured) {
            putenv($this->originalImageUploadEnv === false
                ? 'IMAGE_UPLOAD_PATH'
                : 'IMAGE_UPLOAD_PATH=' . $this->originalImageUploadEnv);
            $this->imageUploadEnvCaptured = false;
        }

        parent::tearDown();
    }

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->resetMipJson();
        $this->forgetAuthenticatedUser();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    private function resetMipJson(): void
    {
        $class = new ReflectionClass(MipJson::class);
        $defaults = $class->getDefaultProperties();

        foreach ($class->getProperties(ReflectionProperty::IS_STATIC) as $property) {
            $property->setAccessible(true);
            $property->setValue(null, $defaults[$property->getName()] ?? null);
        }
    }

    private function forgetAuthenticatedUser(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        $this->app->forgetInstance('tymon.jwt.provider.auth');
        $this->app->forgetInstance('tymon.jwt.auth');
        Facade::clearResolvedInstance('tymon.jwt.auth');
    }

    protected function makeUser(string $rakRooli, string $arkRooli): Kayttaja
    {
        Utils::setDBUserAsSystem();

        $user = new Kayttaja();
        $user->aktiivinen = true;
        $user->etunimi = 'Testi';
        $user->sukunimi = Str::limit($rakRooli, 30, '');
        $user->sahkoposti = 'mip-test-' . Str::lower(Str::random(12)) . '@example.com';
        $user->salasana = bcrypt(self::TEST_PASSWORD);
        $user->kieli = 'fi';
        $user->rooli = $rakRooli;
        $user->ark_rooli = $arkRooli;
        $user->save();

        return $user->fresh();
    }

    protected function tokenFor(Kayttaja $user): string
    {
        return JWTAuth::fromUser(User::findOrFail($user->id));
    }

    protected function authHeaders(Kayttaja $user): array
    {
        return ['Authorization' => 'Bearer ' . $this->tokenFor($user)];
    }

    protected function lookup(string $table, string $column, $value): int
    {
        $query = DB::table($table)->where($column, $value);
        if (Schema::hasColumn($table, 'poistettu')) {
            $query->whereNull('poistettu');
        }
        $id = $query->orderBy('id')->value('id');

        $this->assertNotNull($id, "No $table row with $column = '$value' in " . self::TEST_DATABASE . '.');

        return (int) $id;
    }

    protected function firstLiveId(string $table): int
    {
        $query = DB::table($table);
        if (Schema::hasColumn($table, 'poistettu')) {
            $query->whereNull('poistettu');
        }
        $id = $query->orderBy('id')->value('id');

        $this->assertNotNull($id, "No live $table rows in " . self::TEST_DATABASE . '.');

        return (int) $id;
    }
}
