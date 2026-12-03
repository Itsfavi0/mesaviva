// Botón de tema claro/oscuro.
//
// Sin elección de la persona, el sitio sigue al dispositivo (<meta name="color-scheme" content="light dark">).
// El botón es de dos estados: cambia al contrario de lo que se ve ahora.
//  - Si ese contrario difiere del tema del dispositivo, se guarda tal cual en localStorage.
//  - Si coincide con el del dispositivo, la persona está deshaciendo su cambio: se borra lo guardado.
// La comparación se hace solo al guardar: si el dispositivo cambia de tema más tarde (por la hora, por ejemplo),
// lo guardado se respeta. El script mínimo que evita el parpadeo está en partials/head.blade.php.

const CLAVE = 'color-scheme';

const meta = () => document.querySelector('meta[name="color-scheme"]');
const dispositivoOscuro = () => window.matchMedia('(prefers-color-scheme: dark)').matches;

function esquemaVisible() {
    const contenido = meta().content;
    if (contenido === 'dark' || contenido === 'light') return contenido;
    return dispositivoOscuro() ? 'dark' : 'light';
}

function guardar(valor) {
    try {
        if (valor === null) localStorage.removeItem(CLAVE);
        else localStorage.setItem(CLAVE, valor);
    } catch (e) {
        // Sin almacenamiento (sitio bloqueado): el cambio vale solo para esta página.
    }
}

function alternar() {
    const destino = esquemaVisible() === 'dark' ? 'light' : 'dark';
    const delDispositivo = dispositivoOscuro() ? 'dark' : 'light';

    if (destino === delDispositivo) {
        guardar(null);
        meta().content = 'light dark';
    } else {
        guardar(destino);
        meta().content = destino;
    }
}

document.addEventListener('click', (evento) => {
    if (evento.target.closest('[data-tema-toggle]')) alternar();
});

// Otra pestaña cambió el tema: esta se pone al día.
window.addEventListener('storage', (evento) => {
    if (evento.key !== CLAVE && evento.key !== null) return;
    let guardado = null;
    try {
        guardado = localStorage.getItem(CLAVE);
    } catch (e) {
        return;
    }
    meta().content = guardado === 'dark' || guardado === 'light' ? guardado : 'light dark';
});
