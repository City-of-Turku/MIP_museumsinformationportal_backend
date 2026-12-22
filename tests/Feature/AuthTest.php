<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_login_with_correct_password_returns_token(): void
    {
        $user = $this->makeUser('katselija', 'katselija');

        $response = $this->postJson('/api/kayttaja/kirjaudu', [
            'kayttajatunnus' => $user->sahkoposti,
            'salasana' => self::TEST_PASSWORD,
        ]);

        $response->assertOk();
        $this->assertNotEmpty($response->json('data.properties.token'));
        $this->assertSame($user->id, $response->json('data.properties.kayttaja.id'));
        $this->assertNull($response->json('data.properties.kayttaja.salasana'));
    }

    public function test_login_works_when_password_hash_uses_another_cost(): void
    {
        $user = $this->makeUser('katselija', 'katselija');
        $user->salasana = Hash::make(self::TEST_PASSWORD, ['rounds' => 5]);
        $user->save();

        $response = $this->postJson('/api/kayttaja/kirjaudu', [
            'kayttajatunnus' => $user->sahkoposti,
            'salasana' => self::TEST_PASSWORD,
        ]);

        $response->assertOk();
        $this->assertNotEmpty($response->json('data.properties.token'));
        $this->assertTrue(Hash::check(self::TEST_PASSWORD, $user->fresh()->salasana));
    }

    public function test_login_with_wrong_password_is_refused(): void
    {
        $user = $this->makeUser('katselija', 'katselija');

        $response = $this->postJson('/api/kayttaja/kirjaudu', [
            'kayttajatunnus' => $user->sahkoposti,
            'salasana' => 'vaara-salasana',
        ]);

        $response->assertStatus(400);
        $this->assertNull($response->json('data.properties.token'));
    }

    public function test_login_of_inactive_user_is_refused(): void
    {
        $user = $this->makeUser('katselija', 'katselija');
        $user->aktiivinen = false;
        $user->save();

        $response = $this->postJson('/api/kayttaja/kirjaudu', [
            'kayttajatunnus' => $user->sahkoposti,
            'salasana' => self::TEST_PASSWORD,
        ]);

        $response->assertStatus(400);
        $this->assertNull($response->json('data.properties.token'));
    }

    public function test_login_of_deleted_user_is_refused(): void
    {
        $user = $this->makeUser('katselija', 'katselija');
        $user->poistettu = now();
        $user->save();

        $response = $this->postJson('/api/kayttaja/kirjaudu', [
            'kayttajatunnus' => $user->sahkoposti,
            'salasana' => self::TEST_PASSWORD,
        ]);

        $response->assertStatus(400);
        $this->assertNull($response->json('data.properties.token'));
    }

    public function test_protected_route_without_token_is_refused(): void
    {
        $this->getJson('/api/kayttaja/kirjaudu')->assertUnauthorized();
    }

    public function test_each_request_is_authenticated_as_its_own_token_user(): void
    {
        $first = $this->makeUser('katselija', 'katselija');
        $second = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');

        $this->getJson('/api/kayttaja/kirjaudu', $this->authHeaders($first))
            ->assertOk()
            ->assertJsonPath('data.content.kayttaja.id', $first->id);

        $this->getJson('/api/kayttaja/kirjaudu', $this->authHeaders($second))
            ->assertOk()
            ->assertJsonPath('data.content.kayttaja.id', $second->id);
    }
}
