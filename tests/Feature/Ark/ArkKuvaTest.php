<?php

namespace Tests\Feature\Ark;

use App\Kayttaja;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ArkKuvaTest extends TestCase
{
    use TutkimusFixtures;

    private function seuraavaLuettelointinumero(Kayttaja $user, array $chain): ?string
    {
        return $this->getJson('/api/ark_kuva/seuraavaluettelointinumero?' . http_build_query([
            'entiteetti_tyyppi' => 17,
            'entiteetti_id' => $chain['loyto_id'],
            'ark_tutkimus_id' => $chain['tutkimus']['id'],
        ]), $this->authHeaders($user))
            ->assertOk()
            ->json('data.properties.luettelointinumero');
    }

    private function storeLoytoKuva(Kayttaja $user, array $chain, string $luettelointinumero): int
    {
        return $this->post('/api/ark_kuva', [
            'tiedosto' => UploadedFile::fake()->image('testikuva.jpg', 800, 600),
            'entiteetti_tyyppi' => 17,
            'entiteetti_id' => $chain['loyto_id'],
            'ark_tutkimus_id' => $chain['tutkimus']['id'],
            'luetteloi' => 'true',
            'luettelointinumero' => $luettelointinumero,
        ], $this->authHeaders($user))
            ->assertOk()
            ->json('data.properties.id');
    }

    private function kuvaRow(int $id): array
    {
        return (array) DB::table('ark_kuva')->where('id', $id)->first();
    }

    public function test_seuraava_luettelointinumero_follows_stored_kuva(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $chain = $this->createChain($user);
        $prefix = 'DT' . $chain['tutkimus']['digikuva_paanumero'];

        $first = $this->seuraavaLuettelointinumero($user, $chain);
        $this->assertSame("$prefix:1", $first);

        $kuvaId = $this->storeLoytoKuva($user, $chain, $first);
        $this->assertSame($first, $this->kuvaRow($kuvaId)['luettelointinumero']);
        $this->assertTrue(DB::table('ark_kuva_loyto')->where('ark_kuva_id', $kuvaId)->where('ark_loyto_id', $chain['loyto_id'])->exists());

        $this->assertSame("$prefix:2", $this->seuraavaLuettelointinumero($user, $chain));
    }

    public function test_katselija_linked_to_tutkimus_can_edit_kuva(): void
    {
        $admin = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $chain = $this->createChain($admin);
        $luettelointinumero = $this->seuraavaLuettelointinumero($admin, $chain);
        $kuvaId = $this->storeLoytoKuva($admin, $chain, $luettelointinumero);

        $katselija = $this->makeUser('katselija', 'katselija');
        $this->postJson("/api/tutkimus/{$chain['tutkimus']['id']}/kayttaja", [
            'lisattavat' => [['id' => $katselija->id]],
            'poistettavat' => [],
        ], $this->authHeaders($admin))->assertOk();

        $this->putJson("/api/ark_kuva/$kuvaId", [
            'luettelointinumero' => $luettelointinumero,
            'kuvaus' => 'Katselijan kuvaus',
        ], $this->authHeaders($katselija))->assertOk();

        $row = $this->kuvaRow($kuvaId);
        $this->assertSame('Katselijan kuvaus', $row['kuvaus']);
        $this->assertSame($katselija->id, $row['muokkaaja']);
    }

    public function test_katselija_not_linked_to_tutkimus_cannot_edit_kuva(): void
    {
        $admin = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $chain = $this->createChain($admin);
        $luettelointinumero = $this->seuraavaLuettelointinumero($admin, $chain);
        $kuvaId = $this->storeLoytoKuva($admin, $chain, $luettelointinumero);
        $before = $this->kuvaRow($kuvaId);

        $katselija = $this->makeUser('katselija', 'katselija');
        $this->putJson("/api/ark_kuva/$kuvaId", [
            'luettelointinumero' => $luettelointinumero,
            'kuvaus' => 'Katselijan kuvaus',
        ], $this->authHeaders($katselija))->assertForbidden();

        $this->assertEquals($before, $this->kuvaRow($kuvaId));
    }
}
