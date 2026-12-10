/*
 * El edificio de «Casa Alba»: suelo de madera, paredes verdes con molduras, ventanales con la ciudad de noche, cuadros, apliques,
 * columnas de mármol, la losa del mezzanine con su baranda de cristal, la escalera con balaustres, el salón privado de cristal,
 * plantas y jardineras. Todo sale de config/salon.php (`ctx.salon`) y se mide en metros del plano; aquí se pasa al centro del salón.
 *
 * Portado del prototipo (bloques «PISO 1» y «PISO 2», `addWall`, `addWindow`, `addFrame`, `addSconce`, `potted`, `buildStairPart`).
 * Las mesas, las sillas, la barra y las arañas van en mobiliario.js.
 */

import * as THREE from 'three';
import { cajaEn, cilindroEn, fusionar, malla } from './geometrias.js';
import { PALETA } from './paleta.js';

const GROSOR_PARED = 0.3;
const GROSOR_LOSA = 0.35;
const PELDANOS = 30;

/** Qué paredes dibujar y cómo (posición, giro de modo que +z local mire hacia adentro, y el largo según el lado). */
const LADOS = ['arriba', 'abajo', 'izquierda', 'derecha'];

/**
 * Esconde las paredes que dan la cara externa a la cámara: así se ve el salón desde cualquier ángulo. Una pared se ve cuando la
 * cámara está del lado de adentro (a más de 60 cm de su plano).
 */
export function ocultarParedes(paredes, camara) {
    const cx = camara.position.x;
    const cz = camara.position.z;
    for (const pared of paredes) {
        pared.grupo.visible = (cx - pared.px) * pared.ox + (cz - pared.pz) * pared.oz <= -0.6;
    }
}

/**
 * @returns {{
 *   pisos: Record<number, { grupo: THREE.Group, mesas: THREE.Group }>,
 *   paredes: { grupo: THREE.Group, px: number, pz: number, ox: number, oz: number }[],
 *   columnas: THREE.Group,
 * }}
 */
export function construirEdificio(ctx) {
    const { salon, calidad, ancho, fondo, entrepiso, alturaDe, enX, enZ, materiales, texturas } = ctx;
    const ligera = calidad === 'ligera';
    const mitadX = ancho / 2;
    const mitadZ = fondo / 2;
    const alturaDePared = (piso) => (piso === 1 ? entrepiso : entrepiso - 0.8);
    const paredes = [];

    const materialesBasicos = new Map(); // un material por ciudad o cuadro
    const conTextura = (clave, textura) => {
        if (!materialesBasicos.has(clave)) {
            materialesBasicos.set(clave, materiales.basico(0xffffff, { map: textura }));
        }
        return materialesBasicos.get(clave);
    };

    /** El brillo de una lámpara (un sprite aditivo). En calidad ligera no hay brillos. */
    function brillo(x, y, z, tamano, opacidad, color = PALETA.brillo) {
        if (ligera) {
            return null;
        }
        const sprite = new THREE.Sprite(new THREE.SpriteMaterial({ map: texturas.brillo, color, blending: THREE.AdditiveBlending, transparent: true, depthWrite: false, opacity: opacidad }));
        sprite.position.set(x, y, z);
        sprite.scale.set(tamano, tamano, 1);
        sprite.renderOrder = 3;
        return sprite;
    }

    // ---------- Paredes ----------

    /** La coordenada `x` local de un punto medido a lo largo de una pared (la pared se mide desde su esquina del plano). */
    const localX = (lado, pos) => ({ arriba: pos - mitadX, abajo: mitadX - pos, izquierda: mitadZ - pos, derecha: pos - mitadZ })[lado];

    /** Una pared de altura completa. Su +z local mira hacia el interior del salón: ventanas, cuadros y apliques van en z positivo. */
    function pared(piso, lado) {
        const largo = lado === 'arriba' || lado === 'abajo' ? ancho : fondo;
        const alto = alturaDePared(piso);
        const [px, pz, giro] = { arriba: [0, -mitadZ, 0], abajo: [0, mitadZ, Math.PI], izquierda: [-mitadX, 0, Math.PI / 2], derecha: [mitadX, 0, -Math.PI / 2] }[lado];

        const grupo = new THREE.Group();
        grupo.position.set(px, 0, pz);
        grupo.rotation.y = giro;
        grupo.add(malla(new THREE.BoxGeometry(largo, alto, GROSOR_PARED), materiales.pared(largo, alto), 0, alto / 2, 0));
        paredes.push({ grupo, px, pz, ox: -Math.sin(giro), oz: -Math.cos(giro) });
        return grupo;
    }

    function ventana(grupo, x, y, w, h, semilla) {
        grupo.add(malla(new THREE.BoxGeometry(w + 0.28, h + 0.28, 0.1), materiales.laton, x, y, 0.17));
        grupo.add(malla(new THREE.PlaneGeometry(w, h), conTextura(`ciudad:${semilla}`, texturas.ciudad(semilla)), x, y, 0.225));
        grupo.add(malla(new THREE.BoxGeometry(0.07, h, 0.05), materiales.laton, x, y, 0.25));
        grupo.add(malla(new THREE.BoxGeometry(w, 0.07, 0.05), materiales.laton, x, y + h * 0.12, 0.25));
    }

    /** Cada tramo de ventana de la configuración se reparte en ventanales de unos 2,2 m con su marco de latón. */
    function ventanales(grupo, piso, lado, lista) {
        const alto = piso === 1 ? 3.1 : 2.6;
        const centro = piso === 1 ? 2.7 : 2.5;
        const base = piso === 1 ? 2.2 : 2.4;
        let contador = 0;

        for (const v of lista) {
            const largo = v.hasta - v.desde;
            const cantidad = Math.max(1, Math.round(largo / 2.8));
            const paso = largo / cantidad;
            for (let i = 0; i < cantidad; i++) {
                ventana(grupo, localX(lado, v.desde + paso * (i + 0.5)), centro, Math.min(base, paso - 0.5), alto, 11 + (contador++ % 4));
            }
        }
    }

    function cuadro(grupo, x, y, w, h, semilla) {
        grupo.add(malla(new THREE.BoxGeometry(w + 0.2, h + 0.2, 0.08), materiales.laton, x, y, 0.19));
        grupo.add(malla(new THREE.PlaneGeometry(w, h), conTextura(`cuadro:${semilla}`, texturas.cuadro(semilla)), x, y, 0.235));
        grupo.add(malla(new THREE.BoxGeometry(w * 0.7, 0.05, 0.1), materiales.laton, x, y + h / 2 + 0.45, 0.22));
        const luz = brillo(x, y + h / 2 + 0.4, 0.5, 1.4, 0.5);
        if (luz) {
            grupo.add(luz);
        }
    }

    function aplique(grupo, x, y) {
        grupo.add(malla(new THREE.BoxGeometry(0.14, 0.4, 0.08), materiales.luz, x, y, 0.2));
        const luz = brillo(x, y, 0.35, 1.7, 0.6);
        if (luz) {
            grupo.add(luz);
        }
    }

    function puerta(grupo, desde, hasta) {
        const w = hasta - desde;
        const x = localX('abajo', (desde + hasta) / 2);
        grupo.add(malla(new THREE.BoxGeometry(w, 3.5, 0.1), materiales.terciopelo, x, 1.75, 0.2));
        grupo.add(malla(new THREE.BoxGeometry(w + 0.3, 0.12, 0.14), materiales.laton, x, 3.56, 0.22));
        grupo.add(malla(new THREE.BoxGeometry(0.1, 0.7, 0.1), materiales.laton, x + w * 0.35, 1.7, 0.3));
    }

    /** Las cuatro paredes de un piso con todo lo que lleva pegado (ventanales, puerta, cuadros, apliques). */
    function paredesDe(piso, grupoDePiso) {
        const deco = salon.pisos[piso].decoracion;

        for (const lado of LADOS) {
            const grupo = pared(piso, lado);
            ventanales(grupo, piso, lado, (deco.ventanas ?? []).filter((v) => v.pared === lado));

            if (deco.puerta?.pared === lado) {
                puerta(grupo, deco.puerta.desde, deco.puerta.hasta);
            }

            let semilla = 31;
            for (const c of (deco.cuadros ?? []).filter((c) => c.pared === lado)) {
                cuadro(grupo, localX(lado, c.pos), c.altura, c.ancho, c.alto, semilla++);
            }
            for (const a of (deco.apliques ?? []).filter((a) => a.pared === lado)) {
                aplique(grupo, localX(lado, a.pos), a.altura);
            }
            grupoDePiso.add(grupo);
        }
    }

    // ---------- Suelos ----------

    function bordeDeLaton(geometria, y) {
        const borde = new THREE.LineSegments(new THREE.EdgesGeometry(geometria), new THREE.LineBasicMaterial({ color: PALETA.laton }));
        borde.position.y = y;
        return borde;
    }

    function sueloDelPiso1(grupo) {
        const geometria = new THREE.BoxGeometry(ancho + 0.6, 0.4, fondo + 0.6);
        grupo.add(malla(geometria, materiales.losa, 0, -0.2, 0));
        grupo.add(bordeDeLaton(geometria, -0.2));

        const tablones = malla(new THREE.PlaneGeometry(ancho, fondo), materiales.madera(ancho / 8, fondo / 8));
        tablones.rotation.x = -Math.PI / 2;
        tablones.position.y = 0.005;
        grupo.add(tablones);
    }

    /** La losa del mezzanine: la forma de `losa`, con el hueco de la escalera, techo oscuro por abajo y madera por arriba. */
    function sueloDelPiso2(grupo) {
        const datos = salon.pisos[2];
        const forma = new THREE.Shape(datos.losa.map(([x, z]) => new THREE.Vector2(enX(x), -enZ(z))));
        const e = datos.escalera;
        forma.holes.push(new THREE.Path([
            new THREE.Vector2(enX(e.x), -enZ(e.z)),
            new THREE.Vector2(enX(e.x), -enZ(e.z + e.largo)),
            new THREE.Vector2(enX(e.x + e.ancho), -enZ(e.z + e.largo)),
            new THREE.Vector2(enX(e.x + e.ancho), -enZ(e.z)),
        ]));

        const geometria = new THREE.ExtrudeGeometry(forma, { depth: GROSOR_LOSA, bevelEnabled: false });
        const losa = new THREE.Mesh(geometria, [materiales.techo, materiales.losa]);
        losa.rotation.x = -Math.PI / 2;
        losa.position.y = -GROSOR_LOSA;
        losa.userData.bloqueaToque = true; // el rayo del toque no debe atravesarla (ver mesaBajo en map3d.js)
        grupo.add(losa);
        const borde = bordeDeLaton(geometria, -GROSOR_LOSA);
        borde.rotation.x = -Math.PI / 2;
        grupo.add(borde);

        const tablones = new THREE.Mesh(new THREE.ShapeGeometry(forma), materiales.madera(1 / 8, 1 / 8));
        tablones.rotation.x = -Math.PI / 2;
        tablones.position.y = 0.005;
        tablones.userData.bloqueaToque = true;
        grupo.add(tablones);

        // Luces empotradas bajo la losa: son el «techo» iluminado del salón de abajo.
        if (!ligera) {
            const disco = new THREE.CircleGeometry(0.14, 16);
            disco.rotateX(Math.PI / 2);
            const luces = [];
            for (const x of [2, 6, 10, 14, 18, 22]) {
                for (const z of [3, 7.5]) {
                    const lampara = new THREE.Mesh(disco, materiales.luz);
                    lampara.position.set(enX(x), -GROSOR_LOSA - 0.01, enZ(z));
                    luces.push(lampara);
                }
            }
            luces.forEach((l) => grupo.add(l));
        }
    }

    // ---------- Decoración suelta ----------

    function planta(grupo, x, z, escala = 1) {
        const maceta = new THREE.LatheGeometry([[0, 0], [0.28, 0], [0.34, 0.1], [0.38, 0.5], [0.34, 0.52], [0.3, 0.45], [0, 0.45]].map(([r, h]) => new THREE.Vector2(r, h)), 18);
        const mx = enX(x);
        const mz = enZ(z);
        grupo.add(malla(maceta, materiales.maderaOscura, mx, 0, mz));
        let n = Math.floor(x * 13 + z * 7) + 100;
        const azar = () => ((n = (n * 1664525 + 1013904223) >>> 0) / 4294967296);
        for (let i = 0; i < 9; i++) {
            const hoja = new THREE.Mesh(new THREE.IcosahedronGeometry(0.28 + azar() * 0.14, 1), i % 2 ? materiales.hoja : materiales.hoja2);
            hoja.position.set(mx + (azar() - 0.5) * 0.5, 0.85 + azar() * 0.9 * escala, mz + (azar() - 0.5) * 0.5);
            hoja.scale.y = 1.2;
            grupo.add(hoja);
        }
        grupo.add(malla(new THREE.CylinderGeometry(0.03, 0.04, 0.8, 6), materiales.maderaOscura, mx, 0.7, mz));
    }

    function jardinera(grupo, x, z) {
        const jx = enX(x);
        const jz = enZ(z);
        grupo.add(malla(new THREE.BoxGeometry(1.8, 0.5, 0.5), materiales.maderaOscura, jx, 0.25, jz));
        [[-0.5, 0], [0, 0.12], [0.5, 0]].forEach(([dx, dy], i) => {
            const hoja = new THREE.Mesh(new THREE.IcosahedronGeometry(0.4, 1), i % 2 ? materiales.hoja : materiales.hoja2);
            hoja.position.set(jx + dx, 0.8 + dy, jz);
            hoja.scale.y = 0.85;
            grupo.add(hoja);
        });
    }

    /** La baranda de cristal con pasamanos de latón y postes, y una tira de luz bajo el borde del mezzanine. */
    function baranda(grupo, puntos) {
        for (let i = 1; i < puntos.length; i++) {
            const [x1, z1] = puntos[i - 1];
            const [x2, z2] = puntos[i];
            const largo = Math.hypot(x2 - x1, z2 - z1);
            const cx = enX((x1 + x2) / 2);
            const cz = enZ((z1 + z2) / 2);
            const giro = -Math.atan2(z2 - z1, x2 - x1);

            const partes = new THREE.Group();
            partes.position.set(cx, 0, cz);
            partes.rotation.y = giro;
            partes.add(malla(new THREE.BoxGeometry(largo, 1, 0.03), materiales.panel, 0, 0.5, 0));
            partes.add(malla(new THREE.BoxGeometry(largo, 0.06, 0.12), materiales.laton, 0, 1.03, 0));
            const postes = Math.max(1, Math.round(largo / 2.4));
            for (let p = 0; p <= postes; p++) {
                partes.add(malla(new THREE.BoxGeometry(0.06, 1.03, 0.06), materiales.laton, -largo / 2 + (p * largo) / postes, 0.52, 0));
            }
            if (largo > 5) {
                partes.add(malla(new THREE.BoxGeometry(largo, 0.04, 0.04), materiales.luz, 0, -GROSOR_LOSA + 0.05, 0.1));
            }
            grupo.add(partes);
        }
    }

    /** El cristal que encierra el salón privado: un lado a lo largo y otro a lo ancho, con postes y rieles de latón y tres lámparas colgantes. */
    function salonPrivado(grupo, datos) {
        const { x, z, ancho: anchoSala, largo, alto } = datos;
        const izquierda = enX(x);
        const derecha = enX(x + anchoSala);
        const fondoSala = enZ(z);
        const frente = enZ(z + largo);

        grupo.add(malla(new THREE.BoxGeometry(0.04, alto, frente - fondoSala), materiales.panel, izquierda, alto / 2, (fondoSala + frente) / 2));
        grupo.add(malla(new THREE.BoxGeometry(derecha - izquierda, alto, 0.04), materiales.panel, (izquierda + derecha) / 2, alto / 2, frente));
        grupo.add(malla(new THREE.BoxGeometry(0.08, alto + 0.1, 0.08), materiales.laton, izquierda, alto / 2 + 0.05, frente));
        grupo.add(malla(new THREE.BoxGeometry(0.04, 0.06, frente - fondoSala), materiales.laton, izquierda, alto + 0.02, (fondoSala + frente) / 2));
        grupo.add(malla(new THREE.BoxGeometry(derecha - izquierda, 0.06, 0.04), materiales.laton, (izquierda + derecha) / 2, alto + 0.02, frente));

        const centroX = (izquierda + derecha) / 2;
        const centroZ = (fondoSala + frente) / 2;
        for (const dx of [-1.4, 0, 1.4]) {
            grupo.add(malla(new THREE.CylinderGeometry(0.008, 0.008, 1.5, 4), materiales.laton, centroX + dx, 3.5, centroZ));
            grupo.add(malla(new THREE.SphereGeometry(0.15, 12, 10), materiales.luz, centroX + dx, 2.7, centroZ));
            const luz = brillo(centroX + dx, 2.7, centroZ, 1.6, 0.7);
            if (luz) {
                grupo.add(luz);
            }
        }
    }

    function columnas(grupo, lista) {
        const alto = entrepiso - 0.35;
        for (const [x, z] of lista) {
            grupo.add(malla(new THREE.CylinderGeometry(0.2, 0.22, alto, 20), materiales.marmol, enX(x), alto / 2, enZ(z)));
            grupo.add(malla(new THREE.CylinderGeometry(0.27, 0.27, 0.1, 20), materiales.laton, enX(x), 0.05, enZ(z)));
            grupo.add(malla(new THREE.CylinderGeometry(0.27, 0.27, 0.1, 20), materiales.laton, enX(x), entrepiso - 0.4, enZ(z)));
        }
    }

    // ---------- Escalera ----------

    /**
     * La escalera de la configuración: sube desde el extremo cercano a la entrada (z mayor) hasta el mezzanine, con peldaños de
     * madera, contrahuellas, zancas y barandas con balaustres. Se reparte en dos tramos, uno en cada piso, para que se esconda con él.
     */
    function escalera(grupo1, grupo2) {
        const e = salon.pisos[1].escalera;
        const subida = entrepiso / PELDANOS;
        const huella = e.largo / PELDANOS;
        const xc = enX(e.x + e.ancho / 2);
        const z0 = enZ(e.z + e.largo);
        const medio = PELDANOS / 2;

        const pendiente = (y0, za, y1, zb) => ({ largo: Math.hypot(za - zb, y1 - y0), angulo: Math.atan2(y1 - y0, za - zb), ym: (y0 + y1) / 2, zm: (za + zb) / 2 });

        function tramo(grupo, desde, hasta, yBase) {
            const peldanos = [];
            const contrahuellas = [];
            const balaustres = [];
            const zancas = [];
            const pasamanos = [];

            for (let i = desde; i < hasta; i++) {
                const y = (i + 1) * subida - yBase;
                const zc = z0 - (i + 0.5) * huella;
                peldanos.push(cajaEn(e.ancho, 0.05, huella + 0.05, xc, y - 0.025, zc + 0.025));
                contrahuellas.push(cajaEn(e.ancho - 0.02, subida - 0.05, 0.02, xc, y - 0.05 - (subida - 0.05) / 2, zc + huella / 2 - 0.01));
                if ((i - desde) % 2 === 0) {
                    for (const lado of [-1, 1]) {
                        balaustres.push(cilindroEn(0.012, 0.012, 0.86, xc + lado * (e.ancho / 2 - 0.03), y + 0.43, zc, 6));
                    }
                }
            }

            const yA = desde * subida - yBase;
            const zA = z0 - desde * huella;
            const yB = hasta * subida - yBase;
            const zB = z0 - hasta * huella;
            const p = pendiente(yA, zA, yB, zB);
            for (const lado of [-1, 1]) {
                const zanca = new THREE.BoxGeometry(0.06, 0.36, p.largo + 0.02);
                zanca.rotateX(p.angulo);
                zanca.translate(xc + lado * (e.ancho / 2 + 0.03), p.ym - 0.2, p.zm);
                zancas.push(zanca);

                const riel = new THREE.CylinderGeometry(0.026, 0.026, p.largo, 10);
                riel.rotateX(p.angulo - Math.PI / 2);
                riel.translate(xc + lado * (e.ancho / 2 - 0.03), p.ym + 0.88, p.zm);
                pasamanos.push(riel);

                const remate = new THREE.SphereGeometry(0.04, 8, 6);
                remate.translate(xc + lado * (e.ancho / 2 - 0.03), yA + 0.88, zA);
                pasamanos.push(remate);
            }

            grupo.add(malla(fusionar(peldanos), materiales.madera(1, 0.5, 0.4)));
            grupo.add(malla(fusionar(contrahuellas), materiales.contrahuella));
            grupo.add(malla(fusionar(zancas), materiales.maderaOscura));
            grupo.add(malla(fusionar(balaustres), materiales.laton));
            grupo.add(malla(fusionar(pasamanos), materiales.laton));
        }

        tramo(grupo1, 0, medio, 0);
        tramo(grupo2, medio, PELDANOS, entrepiso);
    }

    // ---------- Los dos pisos ----------

    const pisos = {};
    const grupoColumnas = new THREE.Group();

    for (const numero of [1, 2]) {
        if (!salon.pisos[numero]) {
            continue;
        }
        const grupo = new THREE.Group();
        grupo.position.y = alturaDe(numero);
        const mesas = new THREE.Group(); // las mesas se dibujan a ras de su propio piso
        pisos[numero] = { grupo, mesas };
    }

    const { 1: piso1, 2: piso2 } = pisos;
    const deco1 = salon.pisos[1].decoracion;
    const deco2 = salon.pisos[2]?.decoracion;

    sueloDelPiso1(piso1.grupo);
    paredesDe(1, piso1.grupo);
    for (const [x, z] of deco1.plantas ?? []) {
        planta(piso1.grupo, x, z);
    }
    columnas(grupoColumnas, deco1.columnas ?? []);
    piso1.grupo.add(grupoColumnas, piso1.mesas);

    if (piso2) {
        sueloDelPiso2(piso2.grupo);
        paredesDe(2, piso2.grupo);
        for (const [x, z] of deco2.plantas ?? []) {
            planta(piso2.grupo, x, z, 0.8);
        }
        for (const [x, z] of deco2.jardineras ?? []) {
            jardinera(piso2.grupo, x, z);
        }
        baranda(piso2.grupo, deco2.baranda ?? []);
        if (deco2.salon_privado) {
            salonPrivado(piso2.grupo, deco2.salon_privado);
        }
        if (deco2.alfombra) {
            const a = deco2.alfombra;
            piso2.grupo.add(malla(new THREE.BoxGeometry(a.ancho, 0.02, a.largo), materiales.camino, enX(a.x + a.ancho / 2), 0.012, enZ(a.z + a.largo / 2)));
        }
        piso2.grupo.add(piso2.mesas);
        escalera(piso1.grupo, piso2.grupo);
    }

    return { pisos, paredes, columnas: grupoColumnas };
}
