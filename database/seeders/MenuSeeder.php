<?php

namespace Database\Seeders;

use App\Models\Alergeno;
use App\Models\Categoria;
use App\Models\Plato;
use Illuminate\Database\Seeder;

/**
 * Menú peruano de demostración: la carta completa de Renzo, 30 platos en 5 categorías, con las fotos de public/images/menu.
 *
 * Los nombres, las descripciones y las fotos salen de la carta de Renzo (R2 y R3); las fotos se comprimieron a WebP de 1200 px.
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
        ['categoria' => 'Entradas frías y tiraditos', 'nombre' => 'Causa de cangrejo o langostinos', 'precio' => 54.00, 'foto' => 'causa-de-cangrejo-o-langostinos',
            'descripcion' => 'Papa amarilla sedosa, palta laminada y mayonesa de ají limo.', 'alergenos' => ['mariscos', 'huevo']],
        ['categoria' => 'Entradas frías y tiraditos', 'nombre' => 'Pulpo al olivo de autor', 'precio' => 58.00, 'foto' => 'pulpo-al-olivo-de-autor',
            'descripcion' => 'Tentáculo de pulpo cocido a baja temperatura con salsa de aceituna botija y alcaparras fritas.', 'alergenos' => ['mariscos']],
        ['categoria' => 'Entradas frías y tiraditos', 'nombre' => 'Conchitas a la chalaca contemporáneas', 'precio' => 56.00, 'foto' => 'conchitas-a-la-chalaca-contemporaneas',
            'descripcion' => 'Conchas de abanico curadas con leche de tigre de ají charapita y aire cítrico.', 'alergenos' => ['mariscos']],
        ['categoria' => 'Entradas frías y tiraditos', 'nombre' => 'Carpaccio de lomo fino andino', 'precio' => 50.00, 'foto' => 'carpaccio-de-lomo-fino-andino',
            'descripcion' => 'Láminas de res, queso andino madurado, aceite de trufa y brotes de cilantro.', 'alergenos' => ['lácteos']],
        ['categoria' => 'Entradas calientes y bocados', 'nombre' => 'Anticuchos de corazón de res', 'precio' => 42.00, 'foto' => 'anticuchos-de-corazon-de-res',
            'descripcion' => 'Brochetas a la parrilla con marinada de ají panca, papa cocktail dorada y salsa de huacatay.', 'alergenos' => []],
        ['categoria' => 'Entradas calientes y bocados', 'nombre' => 'Causa tibia de pato confitado', 'precio' => 46.00, 'foto' => 'causa-tibia-de-pato-confitado',
            'descripcion' => 'Masa de papa amarilla con pato deshilachado lento y salsa criolla de maracuyá.', 'alergenos' => []],
        ['categoria' => 'Entradas calientes y bocados', 'nombre' => 'Choros a la chalaca gratinados', 'precio' => 44.00, 'foto' => 'choros-a-la-chalaca-gratinados',
            'descripcion' => 'Mejillones con pico de gallo fresco y toque ligero de parmesano andino.', 'alergenos' => ['mariscos', 'lácteos']],
        ['categoria' => 'Entradas calientes y bocados', 'nombre' => 'Empanaditas de ají de gallina', 'precio' => 34.00, 'foto' => 'empanaditas-de-aji-de-gallina',
            'descripcion' => 'Masa hojaldrada rellena de guiso cremoso de ají amarillo y pecanas tostadas.', 'alergenos' => ['gluten', 'lácteos', 'frutos secos']],
        ['categoria' => 'Entradas calientes y bocados', 'nombre' => 'Croquetas de carapulcra', 'precio' => 36.00, 'foto' => 'croquetas-de-carapulcra',
            'descripcion' => 'Crocantes por fuera con corazón cremoso de papa seca y maní tostado.', 'alergenos' => ['maní', 'gluten', 'huevo']],
        ['categoria' => 'Entradas calientes y bocados', 'nombre' => 'Tamalito verde relleno', 'precio' => 32.00, 'foto' => 'tamalito-verde-relleno',
            'descripcion' => 'Masa de choclo tierno con huacatay, aceituna y cerdo braseado.', 'alergenos' => []],
        ['categoria' => 'Sopas, cremas y arroces', 'nombre' => 'Chupe de camarones de río', 'precio' => 46.00, 'foto' => 'chupe-de-camarones-de-rio',
            'descripcion' => 'Caldo concentrado con camarones, arroz, huevo escalfado, queso fresco y muña.', 'alergenos' => ['mariscos', 'huevo', 'lácteos']],
        ['categoria' => 'Sopas, cremas y arroces', 'nombre' => 'Sudado de pescado en chicha de jora', 'precio' => 56.00, 'foto' => 'sudado-de-pescado-en-chicha-de-jora',
            'descripcion' => 'Pesca local cocida en su jugo con tomate, cebolla, ají amarillo y yuca.', 'alergenos' => ['pescado']],
        ['categoria' => 'Sopas, cremas y arroces', 'nombre' => 'Parihuela marina', 'precio' => 64.00, 'foto' => 'parihuela-marina',
            'descripcion' => 'Concentrado robusto de mariscos, cangrejo y pescado con toque picante de ají limo.', 'alergenos' => ['pescado', 'mariscos']],
        ['categoria' => 'Sopas, cremas y arroces', 'nombre' => 'Arroz con mariscos al estilo de la casa', 'precio' => 60.00, 'foto' => 'arroz-con-mariscos-al-estilo-de-la-casa',
            'descripcion' => 'Arroz meloso con calamar, langostinos, conchas y aderezo de ají mirasol.', 'alergenos' => ['mariscos']],
        ['categoria' => 'Sopas, cremas y arroces', 'nombre' => 'Arroz con pato al cilantro', 'precio' => 58.00, 'foto' => 'arroz-con-pato-al-cilantro',
            'descripcion' => 'Arroz verde aromático con pierna de pato dorada y cerveza negra.', 'alergenos' => ['gluten']],
        ['categoria' => 'Sopas, cremas y arroces', 'nombre' => 'Tacu tacu con mariscos en salsa criolla', 'precio' => 62.00, 'foto' => 'tacu-tacu-con-mariscos-en-salsa-criolla',
            'descripcion' => 'Mezcla dorada de frejol y arroz coronada con mariscos salteados.', 'alergenos' => ['mariscos']],
        ['categoria' => 'Fondos de carnes y aves', 'nombre' => 'Lomo saltado de res', 'precio' => 62.00, 'foto' => 'lomo-saltado-de-res',
            'descripcion' => 'Cortes de lomo al wok con cebolla roja, tomate, sillao, papas nativas y arroz blanco.', 'alergenos' => ['soya', 'gluten']],
        ['categoria' => 'Fondos de carnes y aves', 'nombre' => 'Asado de tira braseado', 'precio' => 68.00, 'foto' => 'asado-de-tira-braseado',
            'descripcion' => 'Corte cocido lentamente por horas con reducción de vino tinto, puré de papa amarilla y chalaca.', 'alergenos' => ['lácteos']],
        ['categoria' => 'Fondos de carnes y aves', 'nombre' => 'Seco de cabrito o cordero al norteño', 'precio' => 66.00, 'foto' => 'seco-de-cabrito-o-cordero-al-norteno',
            'descripcion' => 'Carne tierna guisada con culantro, chicha de jora y frejoles cremosos.', 'alergenos' => []],
        ['categoria' => 'Fondos de carnes y aves', 'nombre' => 'Ají de gallina tradicional', 'precio' => 54.00, 'foto' => 'aji-de-gallina-tradicional',
            'descripcion' => 'Suprema jugosa en salsa aterciopelada de ají amarillo, pan, leche, pecanas y huevo.', 'alergenos' => ['gluten', 'lácteos', 'frutos secos', 'huevo']],
        ['categoria' => 'Fondos de carnes y aves', 'nombre' => 'Filete de alpaca a la parrilla', 'precio' => 72.00, 'foto' => 'filete-de-alpaca-a-la-parrilla',
            'descripcion' => 'Corte magro andino con reducción de frutos rojos o aguaymanto y tubérculos asados.', 'alergenos' => []],
        ['categoria' => 'Fondos de carnes y aves', 'nombre' => 'Cuy crocante o confitado', 'precio' => 64.00, 'foto' => 'cuy-crocante-o-confitado',
            'descripcion' => 'Presentación refinada de cuy con salsa de ají panca y papas andinas.', 'alergenos' => []],
        ['categoria' => 'Fondos de carnes y aves', 'nombre' => 'Pachamanca de autor', 'precio' => 70.00, 'foto' => 'pachamanca-de-autor',
            'descripcion' => 'Carnes y tubérculos aromatizados con chincho, huacatay y hierbas serranas.', 'alergenos' => []],
        ['categoria' => 'Postres', 'nombre' => 'Suspiro a la limeña', 'precio' => 28.00, 'foto' => 'suspiro-a-la-limena',
            'descripcion' => 'Manjar blanco sedoso coronado con merengue al oporto y canela en polvo.', 'alergenos' => ['lácteos', 'huevo']],
        ['categoria' => 'Postres', 'nombre' => 'Tarta tibia de maracuyá', 'precio' => 30.00, 'foto' => 'tarta-tibia-de-maracuya',
            'descripcion' => 'Masa sablé, crema ácida de maracuyá y helado artesanal de vainilla.', 'alergenos' => ['gluten', 'lácteos', 'huevo']],
        ['categoria' => 'Postres', 'nombre' => 'Picarones con miel de chancaca', 'precio' => 26.00, 'foto' => 'picarones-con-miel-de-chancaca',
            'descripcion' => 'Aros fritos de camote y zapallo bañados en miel especiada con anís y clavo.', 'alergenos' => ['gluten']],
        ['categoria' => 'Postres', 'nombre' => 'Pie de lúcuma con chocolate bitter', 'precio' => 32.00, 'foto' => 'pie-de-lucuma-con-chocolate-bitter',
            'descripcion' => 'Crema de lúcuma peruana sobre base de cacao oscuro y crocantes de avellana.', 'alergenos' => ['frutos secos', 'gluten', 'lácteos']],
        ['categoria' => 'Postres', 'nombre' => 'Crema volteada de coco y cacao', 'precio' => 28.00, 'foto' => 'crema-volteada-de-coco-y-cacao',
            'descripcion' => 'Versión suave con caramelo ligero y nibs de cacao amazónico.', 'alergenos' => ['lácteos', 'huevo']],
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
