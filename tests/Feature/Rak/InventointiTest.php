<?php

namespace Tests\Feature\Rak;

use App\Kayttaja;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventointiTest extends TestCase
{
    use KiinteistoFixtures;

    private function createProjekti(Kayttaja $user, Kayttaja $inventoija): int
    {
        $lajiId = DB::table('inventointiprojekti_laji')
            ->where('tekninen_projekti', false)
            ->where('aktiivinen', true)
            ->orderBy('id')
            ->value('id');
        $this->assertNotNull($lajiId, 'No non-technical inventointiprojekti_laji in ' . self::TEST_DATABASE . '.');

        return $this->postJson('/api/inventointiprojekti', [
            'nimi' => 'Testiprojekti ' . Str::random(10),
            'kuvaus' => 'Testikuvaus',
            'toimeksiantaja' => 'Testitoimeksiantaja',
            'tyyppi_id' => $this->firstLiveId('inventointiprojektityyppi'),
            'laji_id' => $lajiId,
            'ajanjakso' => [['alkupvm' => '2026-01-01', 'loppupvm' => '2026-12-31']],
            'kunnat' => [['id' => DB::table('kyla')->where('id', $this->kylaId())->value('kunta_id')]],
            'inventoijat' => [['inventoija_id' => $inventoija->id]],
        ], $this->authHeaders($user))
            ->assertOk()
            ->json('data.properties.id');
    }

    private function inventointitieto(int $projektiId, Kayttaja $inventoija): array
    {
        return [
            'inventointiprojekti_id' => $projektiId,
            'inventoija_id' => $inventoija->id,
            'inventointipaiva' => '2026-06-01',
            'kenttapaiva' => '2026-06-02',
        ];
    }

    private function postKiinteisto(Kayttaja $user, array $overrides = []): int
    {
        return $this->postJson('/api/kiinteisto', $this->kiinteistoBody($overrides), $this->authHeaders($user))
            ->assertOk()
            ->json('data.properties.id');
    }

    private function createArvoalue(Kayttaja $user, array $overrides = []): int
    {
        $alueId = $this->firstLiveId('alue');

        return $this->postJson('/api/arvoalue', array_merge([
            'alue_id' => $alueId,
            'nimi' => 'Testiarvoalue',
            'aluetyyppi' => ['id' => $this->firstLiveId('aluetyyppi')],
            'inventointinumero' => (int) DB::table('arvoalue')->where('alue_id', $alueId)->max('inventointinumero') + 1,
            'alue' => '22.26 60.445, 22.275 60.445, 22.275 60.46, 22.26 60.46, 22.26 60.445',
        ], $overrides), $this->authHeaders($user))
            ->assertOk()
            ->json('data.properties.id');
    }

    private function assertInventoija(array $projektit, int $projektiId, Kayttaja $inventoija): void
    {
        $projekti = collect($projektit)->firstWhere('id', $projektiId);
        $this->assertNotNull($projekti, 'Inventointiprojekti missing.');
        $this->assertCount(1, $projekti['inventoijat']);
        $this->assertSame($inventoija->id, $projekti['inventoijat'][0]['inventoija_id']);
        $this->assertSame($inventoija->etunimi, $projekti['inventoijat'][0]['etunimi']);
        $this->assertSame($inventoija->sukunimi, $projekti['inventoijat'][0]['sukunimi']);
        $this->assertSame('2026-06-01', substr($projekti['inventoijat'][0]['inventointipaiva'], 0, 10));
    }

    public function test_kiinteisto_lists_inventointiprojekti_with_inventoija(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $inventoija = $this->makeUser('inventoija', 'katselija');
        $projektiId = $this->createProjekti($user, $inventoija);

        $id = $this->postKiinteisto($user, ['inventointiprojekti' => $this->inventointitieto($projektiId, $inventoija)]);

        $projektit = $this->getJson("/api/kiinteisto/$id", $this->authHeaders($user))
            ->assertOk()
            ->json('data.properties.inventointiprojektit');
        $this->assertInventoija($projektit, $projektiId, $inventoija);
    }

    public function test_arvoalue_lists_only_kiinteistot_inside_aluerajaus(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $inside = $this->postKiinteisto($user, ['sijainti' => '22.266667 60.451667']);
        $outside = $this->postKiinteisto($user, ['sijainti' => '22.466667 60.651667']);
        $arvoalueId = $this->createArvoalue($user);

        $ids = collect($this->getJson("/api/arvoalue/$arvoalueId/kiinteistot", $this->authHeaders($user))
            ->assertOk()
            ->json('data.features'))
            ->pluck('properties.id')
            ->all();

        $this->assertContains($inside, $ids);
        $this->assertNotContains($outside, $ids);
    }

    public function test_arvoalue_lists_inventointiprojekti_with_inventoija(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $inventoija = $this->makeUser('inventoija', 'katselija');
        $projektiId = $this->createProjekti($user, $inventoija);

        $id = $this->createArvoalue($user, ['inventointiprojekti' => $this->inventointitieto($projektiId, $inventoija)]);

        $projektit = $this->getJson("/api/arvoalue/$id", $this->authHeaders($user))
            ->assertOk()
            ->json('data.properties.inventointiprojektit');
        $this->assertInventoija($projektit, $projektiId, $inventoija);
    }
}
