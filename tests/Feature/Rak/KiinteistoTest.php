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

    private function searchIds(array $params, array $headers): array
    {
        $features = $this->getJson('/api/kiinteisto?' . http_build_query($params), $headers)
            ->assertOk()
            ->json('data.features');

        return array_column(array_column($features, 'properties'), 'id');
    }

    public function test_map_search_finds_kiinteisto_only_inside_the_area(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $headers = $this->authHeaders($user);
        $id = $this->createKiinteisto($user);
        $tunnus = ['kiinteistotunnus' => $this->kiinteistoRow($id)['kiinteistotunnus']];

        $this->assertSame([$id], $this->searchIds($tunnus + ['aluerajaus' => '22.26 60.45,22.27 60.455'], $headers));
        $this->assertSame([], $this->searchIds($tunnus + ['aluerajaus' => '23.26 61.45,23.27 61.455'], $headers));

        $around = '22.26 60.45,22.27 60.45,22.27 60.455,22.26 60.455,22.26 60.45';
        $elsewhere = '23.26 61.45,23.27 61.45,23.27 61.455,23.26 61.455,23.26 61.45';
        $this->assertSame([$id], $this->searchIds($tunnus + ['polygonrajaus' => $around], $headers));
        $this->assertSame([], $this->searchIds($tunnus + ['polygonrajaus' => $elsewhere], $headers));
    }

    public function test_sql_in_polygonrajaus_is_refused(): void
    {
        $headers = $this->authHeaders($this->makeUser('pääkäyttäjä', 'pääkäyttäjä'));
        $json = config('app.json_srid');
        $db = config('app.db_srid');
        $polygon = "0 0,1 0,1 1,0 0))', $json), $db), kiinteiston_sijainti) OR true"
            . " OR ST_Contains(ST_Transform(ST_GeomFromText('POLYGON((0 0,1 0,1 1,0 0";

        $response = $this->getJson('/api/kiinteisto?' . http_build_query(['polygonrajaus' => $polygon]), $headers);

        $this->assertNotSame(200, $response->status());
    }
}
