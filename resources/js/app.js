import './theme';

import Alpine from 'alpinejs';
import carrito from './carrito';

window.Alpine = Alpine;

// El carrito de la carta (resources/js/carrito.js): la vista lo monta con x-data="carrito(...)".
Alpine.data('carrito', carrito);

Alpine.start();
