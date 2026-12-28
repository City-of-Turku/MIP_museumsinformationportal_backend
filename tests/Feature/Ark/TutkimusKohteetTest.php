<?php

namespace Tests\Feature\Ark;

use App\Integrations\Finna\FinnaService;
use App\Kayttaja;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use ReflectionMethod;
use Tests\TestCase;

class TutkimusKohteetTest extends TestCase
{
    use KohdeFixtures;
    use TutkimusFixtures;

    private function updateTutkimus(Kayttaja $user, int $id, array $properties): void
    {
        $this->putJson("/api/tutkimus/$id", ['properties' => array_merge([
            'nimi' => 'Testitutkimus',
            'tutkimuslaji' => ['id' => $this->lookup('ark_tutkimuslaji', 'nimi_fi', 'Kaivaus')],
        ], $properties)], $this->authHeaders($user))
            ->assertOk();
    }

    private function showTutkimus(Kayttaja $user, int $id): TestResponse
    {
        return $this->getJson("/api/tutkimus/$id", $this->authHeaders($user))->assertOk();
    }

    // [ark_kohde_id => link row id]
    private function links(int $tutkimusId): array
    {
        return DB::table('ark_kohde_tutkimus')
            ->where('ark_tutkimus_id', $tutkimusId)
            ->orderBy('id')
            ->pluck('id', 'ark_kohde_id')
            ->all();
    }

    private function finnaKohde(int $tutkimusId): ?array
    {
        $method = new ReflectionMethod(FinnaService::class, 'getKohde');
        $method->setAccessible(true);

        return $method->invoke(null, $tutkimusId);
    }

    public function test_store_links_kohteet_and_show_returns_them_in_order(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $a = $this->createKohde($user, ['nimi' => 'Testikohde A']);
        $b = $this->createKohde($user, ['nimi' => 'Testikohde B']);

        // Link order differs from kohde id order; duplicates and items without id are ignored.
        $id = $this->createTutkimus($user, ['kohteet' => [
            ['id' => $b], ['id' => $a], ['id' => $b], ['nimi' => 'Ei id:tä'],
        ]])['id'];

        $this->assertCount(2, $this->links($id));
        $read = $this->showTutkimus($user, $id)
            ->assertJsonCount(2, 'data.properties.kohteet')
            ->assertJsonPath('data.properties.kohteet.0.id', $b)
            ->assertJsonPath('data.properties.kohteet.1.id', $a)
            ->assertJsonPath('data.properties.kohde.id', $b);

        foreach ($read->json('data.properties.kohteet') as $kohde) {
            $this->assertArrayHasKey('kunnatkylat', $kohde);
            $this->assertArrayHasKey('kiinteistotrakennukset', $kohde);
        }
    }

    public function test_update_adds_and_removes_and_keeps_unchanged_link_row(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $a = $this->createKohde($user);
        $b = $this->createKohde($user);
        $c = $this->createKohde($user);
        $id = $this->createTutkimus($user, ['kohteet' => [['id' => $a], ['id' => $b]]])['id'];
        $before = $this->links($id);

        $this->updateTutkimus($user, $id, ['kohteet' => [['id' => $b], ['id' => $c]]]);

        $after = $this->links($id);
        $this->assertSame([$b, $c], array_keys($after));
        $this->assertSame($before[$b], $after[$b]);
    }

    public function test_update_with_empty_kohteet_removes_all_links(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $a = $this->createKohde($user);
        $b = $this->createKohde($user);
        $id = $this->createTutkimus($user, ['kohteet' => [['id' => $a], ['id' => $b]]])['id'];

        // kohteet wins over kohde
        $this->updateTutkimus($user, $id, ['kohteet' => [], 'kohde' => ['id' => $a]]);

        $this->assertSame([], $this->links($id));
        $this->showTutkimus($user, $id)
            ->assertJsonPath('data.properties.kohteet', [])
            ->assertJsonMissingPath('data.properties.kohde');
    }

    public function test_saving_without_kohteet_key_uses_kohde(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $a = $this->createKohde($user);
        $b = $this->createKohde($user);
        $id = $this->createTutkimus($user, ['kohde_id' => $a])['id'];
        $this->assertSame([$a], array_keys($this->links($id)));

        $this->updateTutkimus($user, $id, ['kohde' => ['id' => $b]]);
        $this->assertSame([$b], array_keys($this->links($id)));

        $this->updateTutkimus($user, $id, ['kohde' => ['properties' => ['id' => $a]]]);
        $this->assertSame([$a], array_keys($this->links($id)));

        $this->updateTutkimus($user, $id, []);
        $this->assertSame([], $this->links($id));
    }

    public function test_deleted_kohde_is_left_out(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $a = $this->createKohde($user);
        $b = $this->createKohde($user);
        $id = $this->createTutkimus($user, ['kohteet' => [['id' => $a], ['id' => $b]]])['id'];

        $this->deleteJson("/api/kohde/$a", [], $this->authHeaders($user))->assertOk();
        $this->showTutkimus($user, $id)
            ->assertJsonCount(1, 'data.properties.kohteet')
            ->assertJsonPath('data.properties.kohteet.0.id', $b)
            ->assertJsonPath('data.properties.kohde.id', $b);
        $this->assertSame($b, $this->finnaKohde($id)['id']);

        $this->deleteJson("/api/kohde/$b", [], $this->authHeaders($user))->assertOk();
        $this->showTutkimus($user, $id)
            ->assertJsonPath('data.properties.id', $id)
            ->assertJsonPath('data.properties.kohteet', [])
            ->assertJsonMissingPath('data.properties.kohde');
        $this->assertNull($this->finnaKohde($id));
    }

    public function test_katselija_gets_no_tarkastus_muistiinpano(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $katselija = $this->makeUser('katselija', 'katselija');
        $a = $this->createKohde($user, ['tarkastus_muistiinpano' => 'Testimuistiinpano A']);
        $b = $this->createKohde($user, ['tarkastus_muistiinpano' => 'Testimuistiinpano B']);
        $id = $this->createTutkimus($user, ['kohteet' => [['id' => $a], ['id' => $b]]])['id'];
        $this->postJson("/api/tutkimus/$id/kayttaja", [
            'lisattavat' => [['id' => $katselija->id]],
            'poistettavat' => [],
        ], $this->authHeaders($user))->assertOk();

        $this->showTutkimus($user, $id)
            ->assertJsonPath('data.properties.kohteet.1.tarkastus_muistiinpano', 'Testimuistiinpano B');

        $this->showTutkimus($katselija, $id)
            ->assertJsonCount(2, 'data.properties.kohteet')
            ->assertJsonMissingPath('data.properties.kohteet.0.tarkastus_muistiinpano')
            ->assertJsonMissingPath('data.properties.kohteet.1.tarkastus_muistiinpano')
            ->assertJsonMissingPath('data.properties.kohde.tarkastus_muistiinpano');
    }
}
