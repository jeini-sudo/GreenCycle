<?php

namespace Database\Seeders;

use App\Models\ShopItem;
use Illuminate\Database\Seeder;

class ShopItemSeeder extends Seeder
{
    public function run(): void
    {
        ShopItem::updateOrCreate(
            ['name' => 'Acelerador'],
            [
                'price' => 5,
                'description' => 'Reduce el cooldown manual a 30 minutos durante 2 horas.',
            ]
        );

        ShopItem::updateOrCreate(
            ['name' => 'Riego automático'],
            [
                'price' => 8,
                'description' => 'Aplica cuidados automáticos durante 6 horas.',
            ]
        );

        ShopItem::updateOrCreate(
            ['name' => 'Semilla especial'],
            [
                'price' => 15,
                'description' => 'Requiere 3 cuidados por nivel y recompensa 7 monedas.',
            ]
        );
    }
}
