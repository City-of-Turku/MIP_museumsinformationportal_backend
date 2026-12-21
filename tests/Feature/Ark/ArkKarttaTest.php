<?php

namespace Tests\Feature\Ark;

use App\Kayttaja;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ArkKarttaTest extends TestCase
{
    use TutkimusFixtures;

    private function karttatyyppiId(): int
    {
        return $this->lookup('ark_karttatyyppi', 'tyyppi', 'Yksikkökartta');
    }

    private function storeKartta(Kayttaja $user, array $chain, int $karttanumero): TestResponse
    {
        return $this->post('/api/ark_kartta', [
            'tiedosto' => UploadedFile::fake()->create('testikartta.pdf', 20, 'application/pdf'),
            'entiteetti_tyyppi' => 17,
            'entiteetti_id' => $chain['loyto_id'],
            'ark_tutkimus_id' => $chain['tutkimus']['id'],
            'karttanumero' => $karttanumero,
            'tyyppi' => $this->karttatyyppiId(),
        ], $this->authHeaders($user));
    }

    private function isUnique(Kayttaja $user, array $chain, int $karttanumero)
    {
        return $this->getJson('/api/ark_kartta/uniikkikarttanumero?' . http_build_query([
            'karttanumero' => $karttanumero,
            'karttaId' => 0,
            'ark_tutkimus_id' => $chain['tutkimus']['id'],
            'tyyppi' => $this->karttatyyppiId(),
        ]), $this->authHeaders($user))
            ->assertOk()
            ->json('data.properties');
    }

    public function test_kartta_is_stored_and_linked_to_loyto(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $chain = $this->createChain($user);

        $id = $this->storeKartta($user, $chain, 1)->assertOk()->json('data.properties.id');

        $row = DB::table('ark_kartta')->where('id', $id)->first();
        $this->assertSame(1, $row->karttanumero);
        $this->assertSame($this->karttatyyppiId(), $row->tyyppi);
        $this->assertSame($chain['tutkimus']['id'], $row->ark_tutkimus_id);
        $this->assertTrue(DB::table('ark_kartta_loyto')->where('ark_kartta_id', $id)->where('ark_loyto_id', $chain['loyto_id'])->exists());
    }

    public function test_duplicate_karttanumero_is_refused_on_update(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $chain = $this->createChain($user);
        $this->storeKartta($user, $chain, 1)->assertOk();
        $id = $this->storeKartta($user, $chain, 2)->assertOk()->json('data.properties.id');

        $body = [
            'karttatyyppi' => ['id' => $this->karttatyyppiId()],
            'mittakaava' => ['id' => $this->firstLiveId('ark_mittakaava')],
            'koko' => ['id' => $this->firstLiveId('ark_karttakoko')],
        ];

        $this->putJson("/api/ark_kartta/$id", $body + ['karttanumero' => 1], $this->authHeaders($user))->assertStatus(400);
        $this->assertSame(2, DB::table('ark_kartta')->where('id', $id)->value('karttanumero'));

        $this->putJson("/api/ark_kartta/$id", $body + ['karttanumero' => 3], $this->authHeaders($user))->assertOk();
        $this->assertSame(3, DB::table('ark_kartta')->where('id', $id)->value('karttanumero'));
    }

    public function test_uniikkikarttanumero_reports_taken_and_free_numbers(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $chain = $this->createChain($user);
        $this->storeKartta($user, $chain, 1)->assertOk();

        $this->assertFalse($this->isUnique($user, $chain, 1));
        $this->assertTrue($this->isUnique($user, $chain, 2));
    }
}
