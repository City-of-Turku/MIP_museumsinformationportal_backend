<?php

namespace Tests\Feature\Rak;

use Illuminate\Support\Facades\DB;

trait KiinteistoFixtures
{
    private function kylaId(): int
    {
        $id = DB::table('kyla')->whereNull('poistettu')->orderBy('id')->value('id');
        $this->assertNotNull($id, 'No kyla rows in mip_test.');

        return (int) $id;
    }

    private function unusedKiinteistotunnus(): string
    {
        do {
            $tunnus = '999-999-9999-' . str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        } while (DB::table('kiinteisto')->where('kiinteistotunnus', $tunnus)->exists());

        return $tunnus;
    }

    private function kiinteistoBody(array $overrides = []): array
    {
        return array_merge([
            'kyla' => ['id' => $this->kylaId()],
            'kiinteistotunnus' => $this->unusedKiinteistotunnus(),
            'nimi' => 'Testikiinteistö',
            'sijainti' => '22.266667 60.451667',
            'julkinen' => true,
        ], $overrides);
    }

    private function kiinteistoRow(int $id): array
    {
        return (array) DB::table('kiinteisto')->where('id', $id)->first();
    }
}
