// =================================================================
// Pequeños detalles interactivos de GestiÓnate.
// Nada de esto es obligatorio: si JavaScript falla, la app igual funciona.
// =================================================================

// ----- Pantallas "en vivo": cocina y Mis pedidos del garzón -----
// Las partes de la página marcadas con data-vivo se actualizan solas:
// cada 4 segundos se le piden al servidor solo esas partes y se cambia
// lo que sea distinto. La página no se recarga, no salta arriba ni parpadea.
(function () {
    var primera = document.querySelector('[data-vivo-url]');
    if (!primera || !window.fetch) { return; }
    var direccion = primera.getAttribute('data-vivo-url');
    var pausado = false, ocupado = false, vueltas = 0;
    var TEXTOS = { verde: 'A tiempo', amarillo: 'Por vencer', rojo: 'Atrasado' };

    // Reloj de cada tarjeta de cocina: avanza cada segundo y cambia la luz del
    // semáforo (verde hasta el 80 % del tiempo estimado, naranja hasta el 100 %, rojo después)
    function pintarRelojes(avanzar) {
        var atrasados = 0;
        document.querySelectorAll('.tarjeta-kds[data-seg]').forEach(function (tarjeta) {
            var seg = parseInt(tarjeta.getAttribute('data-seg'), 10) || 0;
            if (avanzar) { seg++; tarjeta.setAttribute('data-seg', seg); }
            var reloj = tarjeta.querySelector('[data-reloj]');
            if (reloj) { reloj.textContent = Math.floor(seg / 60) + ':' + String(seg % 60).padStart(2, '0'); }
            if (tarjeta.getAttribute('data-corre') !== '1') { return; }   // en espera: sin semáforo
            var estimado = (parseInt(tarjeta.getAttribute('data-est'), 10) || 1) * 60;
            var luz = seg < estimado * 0.8 ? 'verde' : (seg <= estimado ? 'amarillo' : 'rojo');
            if (luz === 'rojo') { atrasados++; }
            if (!tarjeta.classList.contains(luz)) {
                tarjeta.classList.remove('verde', 'amarillo', 'rojo');
                tarjeta.classList.add(luz);
                var texto = tarjeta.querySelector('[data-luz]');
                if (texto) { texto.textContent = TEXTOS[luz]; }
            }
        });
        var aviso = document.querySelector('[data-atrasados]');
        if (aviso) { aviso.hidden = atrasados === 0; aviso.querySelector('b').textContent = atrasados; }
    }
    setInterval(function () { pintarRelojes(true); }, 1000);

    // Pide las partes al servidor y reemplaza solo las que cambiaron
    function actualizar() {
        if (ocupado) { return; }
        ocupado = true;
        fetch(direccion, { credentials: 'same-origin', cache: 'no-store' })
            .then(function (respuesta) {
                // Si la sesión venció, el servidor manda al login: ahí sí se recarga
                if (respuesta.redirected || !respuesta.ok) { location.reload(); throw new Error('sesion'); }
                return respuesta.text();
            })
            .then(function (html) {
                var caja = document.createElement('div');
                caja.innerHTML = html;
                caja.querySelectorAll('[data-vivo]').forEach(function (nueva) {
                    var actual = document.querySelector('[data-vivo="' + nueva.getAttribute('data-vivo') + '"]');
                    if (!actual) { return; }
                    if (actual.getAttribute('data-firma') === nueva.getAttribute('data-firma')) {
                        // Nada cambió: solo se ponen los relojes a la hora del servidor
                        nueva.querySelectorAll('[data-pedido][data-seg]').forEach(function (t) {
                            var mia = actual.querySelector('[data-pedido="' + t.getAttribute('data-pedido') + '"]');
                            if (mia) { mia.setAttribute('data-seg', t.getAttribute('data-seg')); }
                        });
                        return;
                    }
                    // Cambió: se anota qué pedidos ya estaban, para animar solo los nuevos
                    var antes = {};
                    actual.querySelectorAll('[data-pedido]').forEach(function (t) { antes[t.getAttribute('data-pedido')] = true; });
                    actual.innerHTML = nueva.innerHTML;
                    actual.setAttribute('data-firma', nueva.getAttribute('data-firma'));
                    actual.querySelectorAll('[data-pedido]').forEach(function (t) {
                        if (!antes[t.getAttribute('data-pedido')]) { t.classList.add('recien-llegado'); }
                    });
                });
                pintarRelojes(false);
                // Marca para saber desde afuera que la pantalla ya se actualizó
                vueltas++;
                document.body.setAttribute('data-vivo-vueltas', vueltas);
                document.dispatchEvent(new CustomEvent('vivo-actualizado'));
            })
            .catch(function () {})
            .then(function () { ocupado = false; });
    }
    setInterval(function () { if (!pausado && !document.hidden) { actualizar(); } }, 4000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden && !pausado) { actualizar(); } });

    // Botón para pausar y seguir (da tiempo para leer con calma)
    var boton = document.getElementById('pausar-vivo');
    if (boton) {
        boton.addEventListener('click', function () {
            pausado = !pausado;
            boton.setAttribute('aria-pressed', pausado ? 'true' : 'false');
            boton.classList.toggle('pausado', pausado);
            document.getElementById('texto-vivo').textContent = pausado ? 'Pausa' : 'En vivo';
            if (!pausado) { actualizar(); }
        });
    }

    // Botones "Preparar", "Listo" y "Entregar": se envían sin recargar la página
    document.addEventListener('submit', function (evento) {
        var form = evento.target;
        if (!form.closest || !form.closest('[data-vivo]') || !/cambiar_estado\.php$/.test(form.getAttribute('action') || '')) { return; }
        evento.preventDefault();
        var boton = form.querySelector('button');
        if (boton) { boton.disabled = true; }
        fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
            .then(function (respuesta) { return respuesta.json(); })
            .then(function (datos) {
                if (!datos.ok) { location.reload(); return; }   // algo falló: al recargar se ve el aviso
                actualizar();
            })
            .catch(function () { location.reload(); });
    });
})();

// Modo pantalla de la cocina: fondo oscuro y letra grande para la TV.
// Se recuerda en este navegador (si el navegador no lo permite, igual funciona).
document.addEventListener('DOMContentLoaded', function () {
    var boton = document.getElementById('modo-pantalla');
    if (!boton) return;
    function aplicar(activo) {
        document.body.classList.toggle('modo-pantalla', activo);
        boton.setAttribute('aria-pressed', activo ? 'true' : 'false');
    }
    var guardado = false;
    try { guardado = localStorage.getItem('gestionate-modo-pantalla') === '1'; } catch (e) {}
    aplicar(guardado);
    boton.addEventListener('click', function () {
        var activo = !document.body.classList.contains('modo-pantalla');
        aplicar(activo);
        try { localStorage.setItem('gestionate-modo-pantalla', activo ? '1' : '0'); } catch (e) {}
        // Pantalla completa si el navegador lo permite
        if (activo && document.documentElement.requestFullscreen) {
            document.documentElement.requestFullscreen().catch(function () {});
        } else if (!activo && document.fullscreenElement) {
            document.exitFullscreen();
        }
    });
});

// Reloj de la barra de arriba (hora actual)
document.addEventListener('DOMContentLoaded', function () {
    var reloj = document.querySelector('[data-reloj]');
    if (!reloj) return;
    setInterval(function () {
        var ahora = new Date();
        reloj.textContent = String(ahora.getHours()).padStart(2, '0') + ':' + String(ahora.getMinutes()).padStart(2, '0');
    }, 10000);
});

// Login en modo demostración: los botones rellenan el correo y la clave de prueba
document.addEventListener('DOMContentLoaded', function () {
    var grupo = document.querySelector('.cuentas-demo');
    if (!grupo) return;
    grupo.querySelectorAll('[data-demo]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            document.getElementById('correo').value = boton.getAttribute('data-demo');
            document.getElementById('clave').value = grupo.getAttribute('data-clave');
            boton.closest('section').querySelector('form').submit();
        });
    });
});

// La barra de arriba toma color cuando la persona baja en la página
document.addEventListener('DOMContentLoaded', function () {
    var barra = document.getElementById('barra-app');
    if (!barra) return;
    function revisar() {
        barra.classList.toggle('con-fondo', window.scrollY > 20);
    }
    window.addEventListener('scroll', revisar, { passive: true });
    revisar();
});

// Los avisos verdes (todo salió bien) se esconden solos después de 4 segundos
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.alert-success.alert-dismissible').forEach(function (aviso) {
        setTimeout(function () {
            aviso.classList.add('desaparecer');
            setTimeout(function () { aviso.remove(); }, 400);
        }, 4000);
    });
});

// Botón con forma de ojo para ver u ocultar la contraseña
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-ver-clave]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            var campo = document.getElementById(boton.getAttribute('data-ver-clave'));
            var mostrar = campo.type === 'password';
            campo.type = mostrar ? 'text' : 'password';
            boton.classList.toggle('visible', mostrar);
            boton.setAttribute('aria-label', mostrar ? 'Ocultar contraseña' : 'Mostrar contraseña');
        });
    });
});

// Formulario de nuevo pedido: botones + y −, total en pesos,
// cantidad de platos y ocultar el número de mesa cuando es para llevar.
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('form-pedido');
    if (!form) return;

    var totalTexto = document.getElementById('total-pedido');
    var cantidadTexto = document.getElementById('cantidad-platos');

    function actualizarTotal() {
        var total = 0;
        var platos = 0;
        form.querySelectorAll('input[data-precio]').forEach(function (campo) {
            var cantidad = parseInt(campo.value, 10) || 0;
            total += cantidad * parseInt(campo.dataset.precio, 10);
            platos += cantidad;
            // Se pinta de celeste el plato que ya fue elegido
            var fila = campo.closest('.item-plato');
            if (fila) fila.classList.toggle('elegido', cantidad > 0);
        });
        totalTexto.textContent = '$' + total.toLocaleString('es-CL');
        if (cantidadTexto) {
            cantidadTexto.textContent = platos === 1 ? '1 plato' : platos + ' platos';
        }
    }

    // Pequeño salto del total para que se note el cambio
    function animarTotal() {
        totalTexto.classList.remove('salto');
        void totalTexto.offsetWidth;
        totalTexto.classList.add('salto');
    }

    // No deja pedir más porciones de las que quedan y avisa al garzón
    function revisarLimite(campo, intentoSubir) {
        var maximo = parseInt(campo.max, 10);
        var valor = parseInt(campo.value, 10) || 0;
        var aviso = campo.closest('.item-plato').querySelector('.aviso-limite');
        if (valor > maximo) {
            campo.value = maximo;
            valor = maximo;
        }
        if (aviso) {
            var lleno = intentoSubir && valor >= maximo && maximo < 50;
            aviso.hidden = !lleno;
            aviso.textContent = lleno ? (maximo === 1 ? 'Solo queda 1 porción de ' : 'Solo quedan ' + maximo + ' porciones de ') + campo.dataset.nombre + '.' : '';
        }
    }

    form.querySelectorAll('[data-cambio]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            var campo = boton.parentElement.querySelector('input');
            var cambio = parseInt(boton.dataset.cambio, 10);
            var maximo = parseInt(campo.max, 10) || 50;
            var antes = parseInt(campo.value, 10) || 0;
            var valor = antes + cambio;
            campo.value = Math.min(maximo, Math.max(0, valor));
            revisarLimite(campo, cambio > 0 && valor > maximo || (cambio > 0 && valor === maximo));
            actualizarTotal();
            animarTotal();
            if (navigator.vibrate) navigator.vibrate(10);   // vibración corta en celulares
        });
    });
    form.querySelectorAll('input[data-precio]').forEach(function (campo) {
        campo.addEventListener('input', function () {
            revisarLimite(campo, (parseInt(campo.value, 10) || 0) >= parseInt(campo.max, 10));
            actualizarTotal();
        });
    });

    // Evita enviar dos veces el mismo pedido si se toca el botón muy rápido
    form.addEventListener('submit', function () {
        var boton = form.querySelector('button[type="submit"]');
        if (boton) { boton.disabled = true; boton.textContent = 'Enviando…'; }
    });

    function mostrarMesa() {
        var llevar = document.getElementById('tipo-llevar').checked;
        document.getElementById('bloque-mesa').style.display = llevar ? 'none' : '';
        var plano = document.getElementById('plano-mesas');
        if (plano) { plano.style.display = llevar ? 'none' : ''; }
    }

    // Plano de mesas: al tocar una mesa se anota en el botón y el plano se cierra
    form.querySelectorAll('input[name="numero_mesa"]').forEach(function (mesa) {
        mesa.addEventListener('change', function () {
            document.getElementById('texto-mesa').textContent = 'Mesa ' + mesa.value;
            var plano = document.getElementById('plano-mesas');
            if (window.bootstrap && plano) { bootstrap.Collapse.getOrCreateInstance(plano).hide(); }
        });
    });
    form.querySelectorAll('input[name="tipo_pedido"]').forEach(function (r) {
        r.addEventListener('change', mostrarMesa);
    });

    mostrarMesa();
    actualizarTotal();
});

// Formularios con data-confirmar piden confirmación antes de enviarse
document.addEventListener('submit', function (evento) {
    var mensaje = evento.target.getAttribute('data-confirmar');
    if (mensaje && !window.confirm(mensaje)) {
        evento.preventDefault();
    }
});

// Botones con data-copiar="texto": copian ese texto (por ejemplo un enlace o el pedido de compra)
document.addEventListener('click', function (evento) {
    var boton = evento.target.closest('[data-copiar]');
    if (!boton) return;
    var origen = boton.getAttribute('data-copiar');
    var texto = origen.charAt(0) === '#' ? document.querySelector(origen).innerText : origen;
    var listo = function () {
        var antes = boton.innerHTML;
        boton.textContent = 'Copiado ✓';
        setTimeout(function () { boton.innerHTML = antes; }, 1800);
    };
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(texto).then(listo);
    } else {
        // Respaldo para cuando el navegador no deja usar el portapapeles
        var area = document.createElement('textarea');
        area.value = texto; document.body.appendChild(area); area.select();
        try { document.execCommand('copy'); listo(); } catch (e) {}
        area.remove();
    }
});



// ----- Plan del día: "¿Qué puedo ofrecer con lo que tengo?" -----
// Deja marcados solo los platos que se pueden preparar con el stock actual
// y calcula el plan de nuevo.
(function () {
    var boton = document.getElementById('solo-lo-que-hay');
    if (!boton) { return; }
    boton.addEventListener('click', function () {
        document.querySelectorAll('#armar-plan input[name="menu[]"]').forEach(function (casilla) {
            casilla.checked = casilla.dataset.alcance !== 'nada';
        });
        document.getElementById('armar-plan').submit();
    });
})();


// ----- Garzón: aviso cuando la cocina deja un pedido listo -----
// Cada 5 segundos la app pregunta al servidor (garzon/avisos.php) qué pedidos
// de este garzón están listos. Si aparece uno nuevo: suena un tono, vibra el
// celular y se muestra un cartel "Mesa X lista para retirar".
// Funciona en todas las pantallas del garzón.
(function () {
    var direccion = document.body.getAttribute('data-avisos');
    var caja = document.getElementById('avisos-listo');
    if (!direccion || !caja || !window.fetch) { return; }

    // Pedidos ya avisados: se guardan mientras dure la sesión del navegador,
    // para no repetir el sonido al cambiar de pantalla.
    var avisados = {};
    try { avisados = JSON.parse(sessionStorage.getItem('avisados') || '{}'); } catch (e) {}
    function guardar() { try { sessionStorage.setItem('avisados', JSON.stringify(avisados)); } catch (e) {} }

    // Sonido: los navegadores no dejan sonar nada hasta que la persona toca
    // la página. Por eso el sonido se "activa" con el primer toque, y si
    // había un aviso esperando, suena en ese momento.
    var audio = null, sonidoPendiente = false;
    function activarSonido() {
        var Clase = window.AudioContext || window.webkitAudioContext;
        if (!Clase) { return; }
        if (!audio) { try { audio = new Clase(); } catch (e) { return; } }
        if (audio.state === 'suspended') { audio.resume(); }
        if (sonidoPendiente) { sonidoPendiente = false; sonar(); }
    }
    ['pointerdown', 'keydown', 'touchstart'].forEach(function (tipo) {
        document.addEventListener(tipo, activarSonido, { passive: true });
    });
    // Dos notas cortas, tipo timbre. Se generan en el navegador: no hay archivo ni internet.
    function sonar() {
        if (!audio || audio.state !== 'running') { sonidoPendiente = true; return; }
        [[880, 0], [1175, 0.18], [880, 0.5], [1175, 0.68]].forEach(function (nota) {
            var tono = audio.createOscillator(), volumen = audio.createGain();
            var inicio = audio.currentTime + nota[1];
            tono.type = 'sine'; tono.frequency.value = nota[0];
            volumen.gain.setValueAtTime(0.0001, inicio);
            volumen.gain.exponentialRampToValueAtTime(0.4, inicio + 0.02);
            volumen.gain.exponentialRampToValueAtTime(0.0001, inicio + 0.16);
            tono.connect(volumen); volumen.connect(audio.destination);
            tono.start(inicio); tono.stop(inicio + 0.18);
        });
    }

    function mostrarCartel(pedido) {
        var cartel = document.createElement('div');
        cartel.className = 'aviso-listo';
        cartel.setAttribute('data-pedido', pedido.id);
        var texto = document.createElement('a');
        texto.className = 'texto';
        texto.href = document.body.getAttribute('data-mis-pedidos') + '#pedido-' + pedido.id;
        texto.textContent = pedido.texto;          // textContent: nunca se interpreta como HTML
        var cerrar = document.createElement('button');
        cerrar.type = 'button'; cerrar.className = 'btn-close';
        cerrar.setAttribute('aria-label', 'Cerrar aviso');
        cerrar.addEventListener('click', function () { cartel.remove(); });
        // Si ya está en "Mis pedidos", al tocar el cartel la lista se actualiza
        texto.addEventListener('click', function (evento) {
            if (location.pathname === texto.pathname) {
                evento.preventDefault(); location.hash = texto.hash; location.reload();
            }
        });
        // Dibujo de campana (va fijo en el código, no viene del servidor)
        cartel.innerHTML = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>';
        cartel.appendChild(texto); cartel.appendChild(cerrar);
        caja.appendChild(cartel);
    }

    function revisar() {
        fetch(direccion, { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (datos) {
                if (!datos || !datos.listos) { return; }
                var vigentes = {}, hayNuevo = false;
                datos.listos.forEach(function (pedido) {
                    vigentes[pedido.id] = true;
                    if (!avisados[pedido.id]) { hayNuevo = true; avisados[pedido.id] = 1; }
                    if (!caja.querySelector('[data-pedido="' + pedido.id + '"]') && avisados[pedido.id] !== 2) {
                        mostrarCartel(pedido);
                    }
                });
                // Si el pedido ya se entregó, su cartel se quita solo
                caja.querySelectorAll('.aviso-listo').forEach(function (cartel) {
                    if (!vigentes[cartel.getAttribute('data-pedido')]) { cartel.remove(); }
                });
                if (hayNuevo) {
                    guardar();
                    sonar();
                    if (navigator.vibrate) { navigator.vibrate([250, 120, 250]); }
                }
            })
            .catch(function () { /* sin conexión: se intenta de nuevo en la próxima vuelta */ });
    }

    // Al cerrar un cartel se recuerda (2 = cerrado) para que no vuelva a salir en otra pantalla
    caja.addEventListener('click', function (evento) {
        var cartel = evento.target.closest('.aviso-listo');
        if (cartel && evento.target.classList.contains('btn-close')) {
            avisados[cartel.getAttribute('data-pedido')] = 2; guardar();
        }
    });

    revisar();
    setInterval(revisar, 5000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) { revisar(); } });
})();


// ----- Tema claro / oscuro: botón sol / luna -----
// Cambia el tema sin recargar la página y recuerda la elección en este navegador.
document.addEventListener('click', function (evento) {
    var boton = evento.target.closest('[data-cambiar-tema]');
    if (!boton) { return; }
    var raiz = document.documentElement;
    var nuevo = raiz.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    raiz.classList.add('tema-cambiando');               // activa la transición suave de colores
    raiz.setAttribute('data-theme', nuevo);
    raiz.setAttribute('data-bs-theme', nuevo);
    try { localStorage.setItem('tema', nuevo); } catch (e) {}
    setTimeout(function () { raiz.classList.remove('tema-cambiando'); }, 260);
});


// ----- Inventario: hoja de compra / merma con botones − y + -----
(function () {
    var hoja = document.getElementById('hoja-movimiento');
    if (!hoja) { return; }
    var cantidad = document.getElementById('cantidad-movimiento');
    var motivo = document.getElementById('motivo-movimiento');

    // Al tocar un ingrediente, la hoja se llena con sus datos
    hoja.addEventListener('show.bs.offcanvas', function (evento) {
        var fila = evento.relatedTarget;
        if (!fila) { return; }
        document.getElementById('id-movimiento').value = fila.getAttribute('data-ingrediente');
        document.getElementById('titulo-movimiento').textContent = fila.getAttribute('data-nombre');
        document.getElementById('stock-movimiento').textContent = fila.getAttribute('data-stock');
        document.getElementById('unidad-movimiento').textContent = fila.getAttribute('data-unidad');
        cantidad.value = '1';
    });

    // Botones − y +: suman o restan 1 (acepta coma decimal, nunca baja de 0)
    hoja.querySelectorAll('[data-paso]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            var actual = parseFloat(String(cantidad.value).replace(',', '.')) || 0;
            var nuevo = Math.max(0, Math.round((actual + parseInt(boton.getAttribute('data-paso'), 10)) * 100) / 100);
            cantidad.value = String(nuevo).replace('.', ',');
        });
    });

    // Compra o merma: cambia el texto del botón y si el motivo es obligatorio
    function tipoElegido() {
        var merma = document.getElementById('tipo-merma').checked;
        document.getElementById('guardar-movimiento').textContent = merma ? 'Guardar merma' : 'Guardar compra';
        document.getElementById('ayuda-motivo').textContent = merma ? '(obligatorio)' : '(opcional)';
        motivo.placeholder = merma ? 'Ej: producto vencido' : 'Ej: compra en la feria';
        motivo.required = merma;
    }
    document.getElementById('tipo-entrada').addEventListener('change', tipoElegido);
    document.getElementById('tipo-merma').addEventListener('change', tipoElegido);
})();

// Resumen del día: el calendario desplegable se cierra al tocar fuera de él o con la tecla Escape
(function () {
    var calendario = document.getElementById('calendario');
    if (!calendario) return;
    document.addEventListener('click', function (evento) {
        if (calendario.open && !calendario.contains(evento.target)) { calendario.open = false; }
    });
    document.addEventListener('keydown', function (evento) {
        if (evento.key === 'Escape') { calendario.open = false; }
    });
})();
