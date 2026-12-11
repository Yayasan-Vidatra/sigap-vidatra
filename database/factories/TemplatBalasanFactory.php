<?php

namespace Database\Factories;

use App\Enums\JenisLaporan;
use App\Models\TemplatBalasan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TemplatBalasan>
 */
class TemplatBalasanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'jenis' => JenisLaporan::Pengaduan,
            'judul' => ucfirst(fake()->unique()->words(3, true)),
            'isi' => fake()->sentence(12),
        ];
    }

    public function wbs(): static
    {
        return $this->state(fn (array $attributes) => ['jenis' => JenisLaporan::Wbs]);
    }
}
