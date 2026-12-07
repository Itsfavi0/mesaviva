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
// Los topes (cantidad por plato, largo de la nota, platos por ronda) llegan en `cfg.limites` desde OrderService:
// no se repiten aquí a mano.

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

        CANTIDAD_MAXIMA: cfg.limites.cantidad_maxima,
        LARGO_MAXIMO_NOTA: cfg.limites.largo_nota,
        LINEAS_MAXIMAS: cfg.limites.lineas_maximas,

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
                existente.cantidad = Math.min(this.CANTIDAD_MAXIMA, existente.cantidad + 1);
            } else {
                if (this.items.length >= this.LINEAS_MAXIMAS) {
                    this.avisar(`Una ronda admite hasta ${this.LINEAS_MAXIMAS} platos distintos. Envía esta y sigue con otra.`, 'error');
                    return;
                }
                this.items.push({ id: plato.id, nombre: plato.nombre, precio: plato.precio, cantidad: 1, notas: '' });
            }

            this.mensaje = null;
            this.avisar(`${plato.nombre}: agregado al pedido.`, 'info');
        },

        cambiar(item, delta) {
            item.cantidad = Math.min(this.CANTIDAD_MAXIMA, Math.max(1, item.cantidad + delta));
        },

        quitar(item) {
            this.items = this.items.filter((otro) => otro !== item);

            if (this.items.length === 0) {
                this.abierto = this.rondas.length > 0 && this.abierto;
            }

            // El botón «Quitar» desaparece con el plato: el foco vuelve a la barra del pedido en vez de perderse.
            this.$nextTick(() => this.$refs.barra?.focus());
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
            // La mesa a la que se envía queda fijada ahora: el selector está bloqueado mientras viaja, pero así
            // una respuesta tardía nunca se anota en otra mesa.
            const reservaEnviada = this.reservaId;
            const mesaEnviada = this.reservaElegida?.etiqueta ?? '';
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
                            notas: item.notas.trim() === '' ? null : item.notas.trim().slice(0, this.LARGO_MAXIMO_NOTA),
                        })),
                    }),
                });

                const datos = await respuesta.json().catch(() => null);

                if (respuesta.status === 201) {
                    // Una consulta de rondas que salió antes de este envío no debe pisar la ronda recién creada.
                    this.consulta++;
                    if (this.reservaId === reservaEnviada) {
                        this.rondas = [...this.rondas, datos];
                    }
                    this.items = [];
                    this.avisar(`Pedido enviado a la cocina${this.modo === 'personal' ? ` (${mesaEnviada})` : ''}: ronda ${datos.ronda}.`, 'ok');
                } else if (respuesta.status === 401 || respuesta.status === 419) {
                    clearInterval(this.sondeo);
                    this.avisar('Tu sesión venció. Recarga la página para volver a entrar.', 'error');
                } else if (respuesta.status === 429) {
                    this.avisar('Estás enviando muy rápido. Espera un momento e inténtalo otra vez.', 'error');
                } else if (respuesta.status === 422 || respuesta.status === 403) {
                    this.avisar(this.primerError(datos), 'error');
                } else {
                    this.sinConfirmar();
                }
            } catch {
                this.sinConfirmar();
            } finally {
                this.enviando = false;
            }
        },

        /**
         * Un error de red (o un 5xx) puede llegar DESPUÉS de que el servidor guardó la ronda. Reenviar a ciegas
         * la duplicaría en la cocina: se vuelven a leer las rondas y se pide mirar antes de reenviar.
         */
        sinConfirmar() {
            this.abierto = true;
            this.avisar('No pudimos confirmar el envío. Mira «Lo que ya pediste» antes de volver a enviar, por si ya llegó a la cocina.', 'error');
            this.cargarRondas();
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
