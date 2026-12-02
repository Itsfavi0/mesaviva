<?php

namespace Database\Seeders;

use App\Models\Alergeno;
use App\Models\Categoria;
use App\Models\Plato;
use Illuminate\Database\Seeder;

/**
 * Menú peruano de demostración: 10 platos en 5 categorías, con las fotos de public/images/menu.
 *
 * Los nombres, las descripciones y las fotos salen de la carta de Renzo (R2 y R3).
 * Los PRECIOS y los ALÉRGENOS son provisionales: R2 no los trae. Los precios son de ejemplo y los
 * alérgenos se dedujeron de los ingredientes de cada descripción; el restaurante debe confirmarlos.
 *
 * Es de datos iniciales: solo siembra si todavía no existe ningún plato (contando los borrados). Una vez que el
 * administrador empieza a usar el menú, volver a sembrar no pisa sus cambios (precio, foto...), no resucita un
 * plato que borró y no recrea lo que renombró (buscar por nombre volvería a crear «Lomo saltado de res»
 * si el administrador lo llamó «Lomo saltado»).
 */
class MenuSeeder extends Seeder
{
    /** @var array<string, int> nombre de la categoría => orden */
    private const CATEGORIAS = [
        'Entradas frías y tiraditos' => 1,
        'Entradas calientes y bocados' => 2,
        'Sopas, cremas y arroces' => 3,
        'Fondos de carnes y aves' => 4,
        'Postres' => 5,
    ];

    /** @var list<array{categoria: string, nombre: string, descripcion: string, precio: float, foto: string, alergenos: list<string>}> */
    private const PLATOS = [
        ['categoria' => 'Entradas frías y tiraditos', 'nombre' => 'Ceviche clásico de pesca del día', 'precio' => 48.00, 'foto' => 'ceviche-clasico-de-pesca-del-dia',
            'descripcion' => 'Pescado blanco fresco en leche de tigre cítrica, camote glaseado y choclo crocantes.', 'alergenos' => ['pescado']],
        ['categoria' => 'Entradas frías y tiraditos', 'nombre' => 'Tiradito de atún ahumado', 'precio' => 52.00, 'foto' => 'tiradito-de-atun-ahumado',
            'descripcion' => 'Cortes finos con emulsión de ají amarillo, sésamo tostado y aceite de huacatay.', 'alergenos' => ['pescado']],
        ['categoria' => 'Entradas calientes y bocados', 'nombre' => 'Anticuchos de corazón de res', 'precio' => 42.00, 'foto' => 'anticuchos-de-corazon-de-res',
            'descripcion' => 'Brochetas a la parrilla con marinada de ají panca, papa cocktail dorada y salsa de huacatay.', 'alergenos' => []],
        ['categoria' => 'Entradas calientes y bocados', 'nombre' => 'Empanaditas de ají de gallina', 'precio' => 34.00, 'foto' => 'empanaditas-de-aji-de-gallina',
            'descripcion' => 'Masa hojaldrada rellena de guiso cremoso de ají amarillo y pecanas tostadas.', 'alergenos' => ['gluten', 'lácteos', 'frutos secos']],
        ['categoria' => 'Sopas, cremas y arroces', 'nombre' => 'Chupe de camarones de río', 'precio' => 46.00, 'foto' => 'chupe-de-camarones-de-rio',
            'descripcion' => 'Caldo concentrado con camarones, arroz, huevo escalfado, queso fresco y muña.', 'alergenos' => ['mariscos', 'huevo', 'lácteos']],
        ['categoria' => 'Sopas, cremas y arroces', 'nombre' => 'Arroz con pato al cilantro', 'precio' => 58.00, 'foto' => 'arroz-con-pato-al-cilantro',
            'descripcion' => 'Arroz verde aromático con pierna de pato dorada y cerveza negra.', 'alergenos' => ['gluten']],
        ['categoria' => 'Fondos de carnes y aves', 'nombre' => 'Lomo saltado de res', 'precio' => 62.00, 'foto' => 'lomo-saltado-de-res',
            'descripcion' => 'Cortes de lomo al wok con cebolla roja, tomate, sillao, papas nativas y arroz blanco.', 'alergenos' => ['soya', 'gluten']],
        ['categoria' => 'Fondos de carnes y aves', 'nombre' => 'Ají de gallina tradicional', 'precio' => 54.00, 'foto' => 'aji-de-gallina-tradicional',
            'descripcion' => 'Suprema jugosa en salsa aterciopelada de ají amarillo, pan, leche, pecanas y huevo.', 'alergenos' => ['gluten', 'lácteos', 'frutos secos', 'huevo']],
        ['categoria' => 'Postres', 'nombre' => 'Suspiro a la limeña', 'precio' => 28.00, 'foto' => 'suspiro-a-la-limena',
            'descripcion' => 'Manjar blanco sedoso coronado con merengue al oporto y canela en polvo.', 'alergenos' => ['lácteos', 'huevo']],
        ['categoria' => 'Postres', 'nombre' => 'Picarones con miel de chancaca', 'precio' => 26.00, 'foto' => 'picarones-con-miel-de-chancaca',
            'descripcion' => 'Aros fritos de camote y zapallo bañados en miel especiada con anís y clavo.', 'alergenos' => ['gluten']],
    ];

    public function run(): void
    {
        if (Plato::withTrashed()->exists()) {
            return;
        }

        foreach (self::CATEGORIAS as $nombre => $orden) {
            Categoria::firstOrCreate(['nombre' => $nombre], ['orden' => $orden]);
        }

        foreach (self::PLATOS as $datos) {
            // withTrashed: un plato que el administrador borró no se vuelve a crear.
            $plato = Plato::withTrashed()->firstOrCreate(
                ['nombre' => $datos['nombre']],
                [
                    'categoria_id' => Categoria::where('nombre', $datos['categoria'])->value('id'),
                    'descripcion' => $datos['descripcion'],
                    'precio' => $datos['precio'],
                    'ruta_imagen' => "images/menu/{$datos['foto']}.webp",
                    'disponible' => true,
                ],
            );

            // Los alérgenos solo se cargan al crear el plato: después son del administrador.
            if ($plato->wasRecentlyCreated) {
                $plato->alergenos()->sync(Alergeno::whereIn('nombre', $datos['alergenos'])->pluck('id'));
            }
        }
    }
}
