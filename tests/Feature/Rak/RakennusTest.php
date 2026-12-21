<?php

namespace Tests\Feature\Rak;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RakennusTest extends TestCase
{
    use KiinteistoFixtures;

    private function rakennusBody(int $kiinteistoId, array $overrides = []): array
    {
        return array_merge([
            'kiinteisto' => ['id' => $kiinteistoId],
            'inventointinumero' => 1,
            'sijainti' => '22.266667 60.451667',
            'purettu' => false,
            'kerroslukumaara' => '2',
            'rakennusvuosi_alku' => 1950,
            'rakennusvuosi_selite' => 'Testiselite',
            'osoitteet' => [
                ['katunimi' => 'Testikatu', 'katunumero' => '1', 'kieli' => 'fi', 'jarjestysnumero' => 1],
            ],
            'muutosvuodet' => [
                ['alkuvuosi' => 1980, 'loppuvuosi' => 1981, 'selite' => 'Testimuutos'],
            ],
            'suunnittelijat' => [],
        ], $overrides);
    }

    private function porrashuoneBody(int $rakennusId, array $overrides = []): array
    {
        return array_merge([
            'rakennus_id' => $rakennusId,
            'huoneistojen_maara' => '4',
            'porrashuonetyyppi' => ['id' => $this->firstLiveId('porrashuonetyyppi')],
            'porrashuoneen_tunnus' => 'A',
        ], $overrides);
    }

    private function row(string $table, int $id): array
    {
        return (array) DB::table($table)->where('id', $id)->first();
    }

    public function test_paakayttaja_creates_reads_edits_and_deletes_rakennus(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $headers = $this->authHeaders($user);
        $kiinteistoId = $this->createKiinteisto($user);
        $body = $this->rakennusBody($kiinteistoId);

        $id = $this->postJson('/api/rakennus', $body, $headers)
            ->assertOk()
            ->json('data.properties.id');
        $this->assertNotNull($id);

        $read = $this->getJson("/api/rakennus/$id", $headers)->assertOk();
        $read->assertJsonPath('data.properties.kiinteisto_id', $kiinteistoId);
        $read->assertJsonPath('data.properties.kiinteisto.id', $kiinteistoId);
        $read->assertJsonPath('data.properties.kerroslukumaara', '2');
        $read->assertJsonPath('data.properties.rakennusvuosi_alku', 1950);
        $read->assertJsonPath('data.properties.rakennusvuosi_selite', 'Testiselite');
        $read->assertJsonCount(1, 'data.properties.osoitteet');
        $read->assertJsonPath('data.properties.osoitteet.0.katunimi', 'Testikatu');
        $read->assertJsonCount(1, 'data.properties.muutosvuodet');
        $read->assertJsonPath('data.properties.muutosvuodet.0.alkuvuosi', 1980);
        $this->assertSame('Point', $read->json('data.geometry.type'));
        $this->assertEqualsWithDelta(22.266667, $read->json('data.geometry.coordinates.0'), 0.00001);
        $this->assertEqualsWithDelta(60.451667, $read->json('data.geometry.coordinates.1'), 0.00001);
        $this->assertSame($user->id, $this->row('rakennus', $id)['luoja']);

        $edited = $this->rakennusBody($kiinteistoId, [
            'kerroslukumaara' => '3',
            'rakennusvuosi_selite' => 'Muokattu selite',
        ]);
        $this->putJson("/api/rakennus/$id", $edited, $headers)->assertOk();

        $this->getJson("/api/rakennus/$id", $headers)
            ->assertOk()
            ->assertJsonPath('data.properties.kerroslukumaara', '3')
            ->assertJsonPath('data.properties.rakennusvuosi_selite', 'Muokattu selite')
            ->assertJsonCount(1, 'data.properties.osoitteet')
            ->assertJsonCount(1, 'data.properties.muutosvuodet');
        $row = $this->row('rakennus', $id);
        $this->assertSame('3', $row['kerroslukumaara']);
        $this->assertSame('Muokattu selite', $row['rakennusvuosi_selite']);
        $this->assertSame($user->id, $row['muokkaaja']);

        $this->deleteJson("/api/rakennus/$id", [], $headers)->assertOk();
        $this->getJson("/api/rakennus/$id", $headers)->assertNotFound();

        $row = $this->row('rakennus', $id);
        $this->assertNotNull($row['poistettu']);
        $this->assertSame($user->id, $row['poistaja']);
    }

    public function test_paakayttaja_creates_edits_and_deletes_porrashuone(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $headers = $this->authHeaders($user);
        $rakennusId = $this->postJson('/api/rakennus', $this->rakennusBody($this->createKiinteisto($user)), $headers)
            ->assertOk()
            ->json('data.properties.id');

        $id = $this->postJson('/api/porrashuone', $this->porrashuoneBody($rakennusId), $headers)
            ->assertOk()
            ->json('data.properties.id');
        $this->assertNotNull($id);
        $this->getJson("/api/porrashuone/$id", $headers)
            ->assertOk()
            ->assertJsonPath('data.properties.rakennus_id', $rakennusId)
            ->assertJsonPath('data.properties.huoneistojen_maara', '4');

        $this->putJson("/api/porrashuone/$id", $this->porrashuoneBody($rakennusId, ['huoneistojen_maara' => '6']), $headers)
            ->assertOk();
        $this->getJson("/api/porrashuone/$id", $headers)
            ->assertOk()
            ->assertJsonPath('data.properties.huoneistojen_maara', '6');
        $this->assertSame('6', $this->row('porrashuone', $id)['huoneistojen_maara']);

        $this->deleteJson("/api/porrashuone/$id", [], $headers)->assertOk();
        $this->getJson("/api/porrashuone/$id", $headers)->assertNotFound();

        $row = $this->row('porrashuone', $id);
        $this->assertNotNull($row['poistettu']);
        $this->assertSame($user->id, $row['poistaja']);
    }
}
