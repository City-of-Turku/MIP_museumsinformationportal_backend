<?php

namespace Tests\Feature\Rak;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    use KiinteistoFixtures;

    private function createKiinteisto(): array
    {
        $admin = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $body = $this->kiinteistoBody();

        $id = $this->postJson('/api/kiinteisto', $body, $this->authHeaders($admin))
            ->assertOk()
            ->json('data.properties.id');

        return [$id, $body];
    }

    public function test_katselija_can_read_kiinteisto(): void
    {
        [$id] = $this->createKiinteisto();
        $katselija = $this->makeUser('katselija', 'katselija');

        $this->getJson("/api/kiinteisto/$id", $this->authHeaders($katselija))
            ->assertOk()
            ->assertJsonPath('data.properties.id', $id);
    }

    public function test_katselija_cannot_create_kiinteisto(): void
    {
        $katselija = $this->makeUser('katselija', 'katselija');
        $body = $this->kiinteistoBody();

        $this->postJson('/api/kiinteisto', $body, $this->authHeaders($katselija))
            ->assertForbidden();

        $this->assertFalse(DB::table('kiinteisto')->where('kiinteistotunnus', $body['kiinteistotunnus'])->exists());
    }

    public function test_katselija_cannot_edit_kiinteisto(): void
    {
        [$id, $body] = $this->createKiinteisto();
        $before = $this->kiinteistoRow($id);
        $katselija = $this->makeUser('katselija', 'katselija');

        $this->putJson("/api/kiinteisto/$id", array_merge($body, ['nimi' => 'Muokattu']), $this->authHeaders($katselija))
            ->assertForbidden();

        $this->assertEquals($before, $this->kiinteistoRow($id));
    }

    public function test_katselija_cannot_delete_kiinteisto(): void
    {
        [$id] = $this->createKiinteisto();
        $before = $this->kiinteistoRow($id);
        $katselija = $this->makeUser('katselija', 'katselija');

        $this->deleteJson("/api/kiinteisto/$id", [], $this->authHeaders($katselija))
            ->assertForbidden();

        $this->assertEquals($before, $this->kiinteistoRow($id));
        $this->assertNull($before['poistettu']);
    }
}
