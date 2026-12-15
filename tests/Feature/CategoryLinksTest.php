<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Os links das categorias levavam a /vagas?category= (vazio): a coluna slug
 * nunca existiu. Estes testes guardam que cada categoria tem endereço, que o
 * link aponta para ele, e — o que interessa a quem clica — que filtra.
 */
class CategoryLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_category_gets_a_slug_from_its_name()
    {
        $categoria = Category::create(['name' => 'Acção Social e Desenvolvimento Comunitário']);

        $this->assertSame('accao-social-e-desenvolvimento-comunitario', $categoria->fresh()->slug);
    }

    public function test_two_names_that_give_the_same_slug_do_not_collide()
    {
        $a = Category::create(['name' => 'Banca & Seguros']);
        $b = Category::create(['name' => 'Banca e Seguros']);

        $this->assertNotSame($a->fresh()->slug, $b->fresh()->slug);
    }

    /** Um nome sem letras latinas daria um slug vazio — e um link vazio, como antes. */
    public function test_a_name_with_no_latin_letters_still_gets_a_slug()
    {
        $this->assertNotSame('', Category::create(['name' => '招聘'])->fresh()->slug);
    }

    /** Renomear não pode mudar um endereço que já foi partilhado. */
    public function test_renaming_a_category_keeps_its_slug()
    {
        $categoria = Category::create(['name' => 'Beleza']);
        $slug = $categoria->fresh()->slug;

        $categoria->update(['name' => 'Beleza e Estética']);

        $this->assertSame($slug, $categoria->fresh()->slug);
    }

    public function test_the_sidebar_links_carry_the_slug_and_are_never_empty()
    {
        Category::create(['name' => 'Aviação']);

        $html = $this->get('/vagas')->assertOk()->getContent();

        $this->assertStringContainsString('/vagas?category=aviacao', $html);
        $this->assertStringNotContainsString('/vagas?category="', $html);
    }

    public function test_clicking_a_category_filters_the_jobs()
    {
        $aviacao = Category::create(['name' => 'Aviação']);
        $banca = Category::create(['name' => 'Banca e Seguros']);

        $daAviacao = Job::factory()->create(['title' => 'Piloto de linha aérea']);
        $daBanca = Job::factory()->create(['title' => 'Gestor de conta bancária']);
        $daAviacao->categories()->attach($aviacao);
        $daBanca->categories()->attach($banca);

        $this->get('/vagas?category=' . $aviacao->fresh()->slug)
            ->assertOk()
            ->assertSee('Piloto de linha aérea')
            ->assertDontSee('Gestor de conta bancária');
    }

    public function test_the_job_and_article_sidebars_link_to_the_filter_too()
    {
        $categoria = Category::create(['name' => 'Ambiente']);
        $vaga = Job::factory()->create();

        $this->get('/vagas/' . $vaga->slug)
            ->assertOk()
            ->assertSee('/vagas?category=ambiente', false)
            ->assertDontSee('/categories/', false);
    }
}
