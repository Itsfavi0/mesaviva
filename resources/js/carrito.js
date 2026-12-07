/*
 * El carrito de la carta (T17).
 *
 * Lo ven los clientes sentados en su mesa y el personal. Cada «Enviar a la cocina» crea una ronda nueva de
 * la reserva (POST /reservas/{reserva}/pedidos); las rondas ya enviadas se leen de
 * GET /reservas/{reserva}/pedidos cada 10 s, para ver cómo avanzan en la cocina.
 *
 * Es un componente de Alpine: la carta lo monta con x-data="carrito(config)". La config llega desde
 * MenuController (modo, reservas posibles y las dos rutas). Todo lo que viene del servidor se escribe con
 * x-text (texto), nunca como HTML: los nombres y las notas los escriben personas.
 */

const CADA_CUANTO = 10000; // milisegundos entre consultas de las rondas
const CANTIDAD_MAXIMA = 20; // igual que OrderService::CANTIDAD_MAXIMA
const LARGO_MAXIMO_NOTA = 255; // igual que OrderService::LARGO_MAXIMO_NOTA

// Cada estado de una ronda lleva su texto y la misma etiqueta de color que usa el resto del sitio.
const ESTILOS = {
    recibido: 'etiqueta etiqueta-nocabe',
    preparando: 'etiqueta etiqueta-apartada',
    listo: 'etiqueta etiqueta-libre',
    entregado: 'etiqueta etiqueta-nocabe',
};

export default function carrito(cfg) {
    return {
        modo: cfg.modo,
        reservas: cfg.reservas,
        // El cliente tiene una sola reserva sentada. El personal elige a propósito: así no manda un pedido a la mesa equivocada.
        reservaId: cfg.modo === 'cliente' ? String(cfg.reservas[0].id) : '',
        items: [],
        rondas: [],
        abierto: false,
        enviando: false,
        mensaje: null,
        tipoMensaje: 'info',
        sondeo: null,
        consulta: 0, // número de la última consulta de rondas: las respuestas viejas se descartan

        LARGO_MAXIMO_NOTA,
        CANTIDAD_MAXIMA,

        init() {
            this.cargarRondas();
            this.sondeo = setInterval(() => {
                if (!document.hidden && !this.enviando) {
                    this.cargarRondas();
                }
            }, CADA_CUANTO);

            // Al cambiar de mesa (personal) se muestran las rondas de esa mesa.
            this.$watch('reservaId', () => {
                this.rondas = [];
                this.mensaje = null;
                this.cargarRondas();
            });
        },

        // ---------- El pedido en armado ----------

        get cantidadTotal() {
            return this.items.reduce((suma, item) => suma + item.cantidad, 0);
        },

        get total() {
            return this.items.reduce((suma, item) => suma + item.cantidad * item.precio, 0);
        },

        get reservaElegida() {
            return this.reservas.find((reserva) => String(reserva.id) === this.reservaId) ?? null;
        },

        get puedeEnviar() {
            return !this.enviando && this.items.length > 0 && this.reservaElegida !== null;
        },

        dinero(monto) {
            return `S/ ${Number(monto).toFixed(2)}`;
        },

        agregar(plato) {
            const existente = this.items.find((item) => item.id === plato.id);

            if (existente) {
                existente.cantidad = Math.min(CANTIDAD_MAXIMA, existente.cantidad + 1);
            } else {
                this.items.push({ id: plato.id, nombre: plato.nombre, precio: plato.precio, cantidad: 1, notas: '' });
            }

            this.mensaje = null;
            this.avisar(`${plato.nombre}: agregado al pedido.`, 'info');
        },

        cambiar(item, delta) {
            item.cantidad = Math.min(CANTIDAD_MAXIMA, Math.max(1, item.cantidad + delta));
        },

        quitar(item) {
            this.items = this.items.filter((otro) => otro !== item);

            if (this.items.length === 0) {
                this.abierto = this.rondas.length > 0 && this.abierto;
            }
        },

        avisar(texto, tipo = 'info') {
            this.mensaje = texto;
            this.tipoMensaje = tipo;
        },

        // ---------- Enviar ----------

        async enviar() {
            if (!this.puedeEnviar) {
                return;
            }

            this.enviando = true;
            this.avisar('Enviando el pedido…', 'info');

            try {
                const respuesta = await fetch(this.urlDe('enviar'), {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                    },
                    body: JSON.stringify({
                        items: this.items.map((item) => ({
                            plato_id: item.id,
                            cantidad: item.cantidad,
                            notas: item.notas.trim() === '' ? null : item.notas.trim().slice(0, LARGO_MAXIMO_NOTA),
                        })),
                    }),
                });

                const datos = await respuesta.json().catch(() => null);

                if (respuesta.status === 201) {
                    this.rondas = [...this.rondas, datos];
                    this.items = [];
                    this.avisar(`Pedido enviado a la cocina: ronda ${datos.ronda}.`, 'ok');
                } else if (respuesta.status === 401 || respuesta.status === 419) {
                    clearInterval(this.sondeo);
                    this.avisar('Tu sesión venció. Recarga la página para volver a entrar.', 'error');
                } else if (respuesta.status === 429) {
                    this.avisar('Estás enviando muy rápido. Espera un momento e inténtalo otra vez.', 'error');
                } else if (respuesta.status === 422 || respuesta.status === 403) {
                    this.avisar(this.primerError(datos), 'error');
                } else {
                    this.avisar('No se pudo enviar el pedido. Revisa tu conexión e inténtalo otra vez.', 'error');
                }
            } catch {
                this.avisar('No se pudo enviar el pedido. Revisa tu conexión e inténtalo otra vez.', 'error');
            } finally {
                this.enviando = false;
            }
        },

        primerError(datos) {
            if (datos?.errors) {
                return Object.values(datos.errors)[0][0];
            }
            return datos?.message ?? 'No se pudo completar el pedido.';
        },

        // ---------- Las rondas ya enviadas ----------

        async cargarRondas() {
            if (this.reservaId === '') {
                return;
            }

            const numero = ++this.consulta;

            try {
                const respuesta = await fetch(this.urlDe('rondas'), { headers: { Accept: 'application/json' } });

                if (respuesta.status === 401 || respuesta.status === 419) {
                    clearInterval(this.sondeo);
                    return;
                }
                if (!respuesta.ok || numero !== this.consulta) {
                    return; // un error pasajero o una respuesta vieja: se espera a la siguiente consulta
                }

                this.rondas = await respuesta.json();
            } catch {
                // Sin conexión por un momento: la siguiente consulta lo arregla.
            }
        },

        urlDe(clave) {
            return cfg.urls[clave].replace('__ID__', this.reservaId);
        },

        estilo(codigo) {
            return ESTILOS[codigo] ?? ESTILOS.recibido;
        },

        resumen(ronda) {
            return ronda.items.map((item) => `${item.cantidad} × ${item.plato}`).join(', ');
        },
    };
}
