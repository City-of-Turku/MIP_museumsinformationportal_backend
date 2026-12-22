<?php

namespace Tests\Feature\Rak;

use App\Rak\Kiinteisto;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KiinteistoTest extends TestCase
{
    use KiinteistoFixtures;

    public function test_paakayttaja_creates_reads_edits_and_deletes_kiinteisto(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $headers = $this->authHeaders($user);
        $body = $this->kiinteistoBody();

        $id = $this->postJson('/api/kiinteisto', $body, $headers)
            ->assertOk()
            ->json('data.properties.id');
        $this->assertNotNull($id);
        $this->assertSame($user->id, Kiinteisto::find($id)->luoja);

        $read = $this->getJson("/api/kiinteisto/$id", $headers)->assertOk();
        $read->assertJsonPath('data.properties.kiinteistotunnus', $body['kiinteistotunnus']);
        $read->assertJsonPath('data.properties.nimi', 'Testikiinteistö');
        $read->assertJsonPath('data.properties.kyla_id', $body['kyla']['id']);
        $this->assertSame('Point', $read->json('data.geometry.type'));
        $this->assertEqualsWithDelta(22.266667, $read->json('data.geometry.coordinates.0'), 0.00001);
        $this->assertEqualsWithDelta(60.451667, $read->json('data.geometry.coordinates.1'), 0.00001);

        $this->putJson("/api/kiinteisto/$id", array_merge($body, ['nimi' => 'Muokattu nimi']), $headers)
            ->assertOk();
        $this->getJson("/api/kiinteisto/$id", $headers)
            ->assertOk()
            ->assertJsonPath('data.properties.nimi', 'Muokattu nimi');
        $this->assertSame($user->id, Kiinteisto::find($id)->muokkaaja);

        $this->deleteJson("/api/kiinteisto/$id", [], $headers)->assertOk();
        $this->getJson("/api/kiinteisto/$id", $headers)->assertNotFound();

        $deleted = $this->kiinteistoRow($id);
        $this->assertNotNull($deleted['poistettu']);
        $this->assertSame($user->id, $deleted['poistaja']);
    }

    public function test_invalid_kiinteistotunnus_is_refused(): void
    {
        $headers = $this->authHeaders($this->makeUser('pääkäyttäjä', 'pääkäyttäjä'));
        $tunnus = '999-999-9999-99X9';

        $response = $this->postJson('/api/kiinteisto', $this->kiinteistoBody(['kiinteistotunnus' => $tunnus]), $headers);

        $response->assertStatus(400);
        $this->assertFalse(DB::table('kiinteisto')->where('kiinteistotunnus', $tunnus)->exists());
    }

    public function test_missing_sijainti_is_refused(): void
    {
        $headers = $this->authHeaders($this->makeUser('pääkäyttäjä', 'pääkäyttäjä'));
        $body = $this->kiinteistoBody();
        unset($body['sijainti']);

        $response = $this->postJson('/api/kiinteisto', $body, $headers);

        $response->assertStatus(400);
        $this->assertFalse(DB::table('kiinteisto')->where('kiinteistotunnus', $body['kiinteistotunnus'])->exists());
    }
}
