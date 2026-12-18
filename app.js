const formatoPrecio = (n, moneda = "ARS") =>
  new Intl.NumberFormat("es-AR", { style: "currency", currency: moneda, maximumFractionDigits: 0 }).format(n);

let PRODUCTOS = []; // catálogo que viene de api/productos.php

function mostrarAviso(texto, esError = false) {
  const aviso = document.getElementById("aviso");
  aviso.textContent = texto;
  aviso.classList.toggle("error", esError);
  aviso.classList.remove("oculto");
  aviso.scrollIntoView({ behavior: "smooth", block: "center" });
}

// ================= CARRITO =================
// El carrito se guarda en el navegador (localStorage) como una lista: [{ id: "producto-1", cantidad: 2 }, ...]
// Solo guardamos el id y la cantidad: el precio siempre lo pone el servidor.

function leerCarrito() {
  try { return JSON.parse(localStorage.getItem("carrito") || "[]"); } catch { return []; }
}

function guardarCarrito(carrito) {
  try { localStorage.setItem("carrito", JSON.stringify(carrito)); } catch {}
  dibujarCarrito();
}

function agregarAlCarrito(id, cantidad) {
  const carrito = leerCarrito();
  const linea = carrito.find((l) => l.id === id);
  if (linea) linea.cantidad = Math.min(10, linea.cantidad + cantidad); // ya estaba: sumo la cantidad
  else carrito.push({ id, cantidad });                                 // es nuevo: lo agrego
  guardarCarrito(carrito);
}

function cambiarCantidad(id, cambio) {
  const carrito = leerCarrito();
  const linea = carrito.find((l) => l.id === id);
  if (!linea) return;
  linea.cantidad = Math.max(1, Math.min(10, linea.cantidad + cambio));
  guardarCarrito(carrito);
}

function quitarDelCarrito(id) {
  guardarCarrito(leerCarrito().filter((l) => l.id !== id));
}

function abrirCarrito(abrir) {
  document.getElementById("carrito").classList.toggle("abierto", abrir);
  document.getElementById("fondo-carrito").classList.toggle("oculto", !abrir);
}

// Dibuja el panel del carrito y el número del botón de arriba
function dibujarCarrito() {
  const carrito = leerCarrito();
  const lista = document.getElementById("carrito-lista");
  if (!lista) return; // esta página no tiene carrito
  document.getElementById("cant-carrito").textContent = carrito.reduce((a, l) => a + l.cantidad, 0);

  lista.innerHTML = "";
  let total = 0;
  for (const linea of carrito) {
    const p = PRODUCTOS.find((x) => x.id === linea.id);
    if (!p) continue;
    total += p.precio * linea.cantidad;
    const fila = document.createElement("div");
    fila.className = "carrito-item";
    fila.innerHTML = `
      <div class="carrito-emoji">${p.emoji || "🛍️"}</div>
      <div class="carrito-info"><strong></strong><small>${formatoPrecio(p.precio, p.moneda)} c/u</small></div>
      <div class="carrito-cant">
        <button type="button" aria-label="Uno menos">−</button>
        <span>${linea.cantidad}</span>
        <button type="button" aria-label="Uno más">+</button>
      </div>
      <div class="carrito-subtotal">${formatoPrecio(p.precio * linea.cantidad, p.moneda)}</div>
      <button type="button" class="carrito-quitar" aria-label="Quitar">✕</button>`;
    fila.querySelector("strong").textContent = p.nombre;
    const [menos, mas] = fila.querySelectorAll(".carrito-cant button");
    menos.onclick = () => cambiarCantidad(p.id, -1);
    mas.onclick = () => cambiarCantidad(p.id, +1);
    fila.querySelector(".carrito-quitar").onclick = () => quitarDelCarrito(p.id);
    lista.appendChild(fila);
  }
  if (!carrito.length) lista.innerHTML = '<p class="carrito-vacio">Tu carrito está vacío.</p>';
  document.getElementById("carrito-total").textContent = formatoPrecio(total);
  document.getElementById("boton-pagar").disabled = carrito.length === 0;
}

// ================= PAGO =================

function mostrarEspera(url) {
  let caja = document.getElementById("espera");
  if (!caja) {
    caja = document.createElement("div");
    caja.id = "espera";
    caja.className = "espera";
    document.body.appendChild(caja);
  }
  caja.innerHTML = `
    <div class="espera-caja">
      <div class="espera-icono">⏳</div>
      <h3>Esperando tu pago…</h3>
      <p>Completá el pago en la pestaña de Mercado Pago. Cuando se procese, acá aparece tu comprobante solo.</p>
      <a class="boton boton-mp" target="_blank" rel="noopener">Abrir Mercado Pago de nuevo</a>
      <button class="espera-cancelar" type="button">Cancelar</button>
    </div>`;
  caja.querySelector("a").href = url;
  return caja;
}

// Pregunta a Mercado Pago cada 3 segundos si ya se pagó; cuando sí, muestra el comprobante
async function esperarPago(ref, codigo, url, pestana) {
  const caja = mostrarEspera(url);
  let activo = true;
  caja.querySelector(".espera-cancelar").onclick = () => {
    activo = false;
    caja.remove();
    try { localStorage.removeItem("pagoPendiente"); } catch {}
  };
  const inicio = Date.now();
  while (activo && Date.now() - inicio < 20 * 60 * 1000) {
    const b = await fetch(`api/buscar-pago.php?ref=${encodeURIComponent(ref)}`).then((x) => x.json()).catch(() => null);
    // Apenas Mercado Pago tiene el pago (aprobado, pendiente o rechazado), mostramos el resultado
    if (b && b.encontrado) {
      try { pestana && pestana.close(); } catch {}
      try { localStorage.removeItem("pagoPendiente"); } catch {}
      if (b.estado === "approved") guardarCarrito([]); // compra hecha: vacío el carrito
      const estado = b.estado === "approved" ? "aprobado"
        : (b.estado === "pending" || b.estado === "in_process") ? "pendiente" : "rechazado";
      window.location.href = `resultado.html?estado=${estado}&producto=${encodeURIComponent(codigo)}&payment_id=${b.id}`;
      return true;
    }
    await new Promise((ok) => setTimeout(ok, 3000));
  }
  return false;
}

// Paga todo lo que hay en el carrito
async function pagarCarrito(boton) {
  const carrito = leerCarrito();
  if (!carrito.length) return;
  const textoOriginal = boton.innerHTML;
  boton.disabled = true;
  boton.textContent = "Conectando con Mercado Pago…";
  // Abrimos la pestaña ya (si no, el navegador la bloquea como popup)
  const pestana = window.open("about:blank", "_blank");
  try {
    const r = await fetch("api/crear-pago.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ items: carrito }), // solo ids y cantidades, nunca precios
    });
    const datos = await r.json();
    if (!r.ok || !datos.url) throw new Error(datos.error || "No se pudo crear el pago");

    const codigo = carrito.length === 1 ? carrito[0].id : "carrito";
    // Guardamos la compra pendiente, por si el pago se hace en esta misma pestaña
    try { localStorage.setItem("pagoPendiente", JSON.stringify({ ref: datos.referencia, id: codigo, url: datos.url })); } catch {}

    abrirCarrito(false);
    if (!pestana) { window.location.href = datos.url; return; } // pestaña bloqueada: vamos en esta
    pestana.location.href = datos.url; // Checkout Pro en otra pestaña
    await esperarPago(datos.referencia, codigo, datos.url, pestana);
  } catch (e) {
    if (pestana) pestana.close();
    abrirCarrito(false);
    mostrarAviso(e.message, true);
  }
  boton.disabled = false;
  boton.innerHTML = textoOriginal;
  dibujarCarrito();
}

// ================= INICIO =================

async function iniciar() {
  document.getElementById("anio").textContent = new Date().getFullYear();

  // Botones del carrito
  document.getElementById("abrir-carrito").onclick = () => abrirCarrito(true);
  document.getElementById("cerrar-carrito").onclick = () => abrirCarrito(false);
  document.getElementById("fondo-carrito").onclick = () => abrirCarrito(false);
  document.getElementById("vaciar-carrito").onclick = () => guardarCarrito([]);
  const botonPagar = document.getElementById("boton-pagar");
  botonPagar.onclick = () => pagarCarrito(botonPagar);

  // Si volvió de pagar en esta misma pestaña, buscamos el pago y mostramos el comprobante
  let pendiente = null;
  try { pendiente = JSON.parse(localStorage.getItem("pagoPendiente") || "null"); } catch {}
  if (pendiente && pendiente.ref) esperarPago(pendiente.ref, pendiente.id, pendiente.url, null);

  const estado = await fetch("api/estado.php").then((r) => r.json()).catch(() => null);
  if (estado && !estado.mercadoPagoConfigurado) {
    mostrarAviso("Mercado Pago todavía no está configurado: falta pegar el Access Token en api/config.php.");
  }

  const lista = document.getElementById("lista");
  try {
    PRODUCTOS = await fetch("api/productos.php").then((r) => r.json());
    lista.innerHTML = "";
    for (const p of PRODUCTOS) {
      const tarjeta = document.createElement("article");
      tarjeta.className = "tarjeta";
      tarjeta.innerHTML = `
        <div class="icono">${p.emoji || "🛍️"}</div>
        <h3></h3>
        <p></p>
        <div class="precio">${formatoPrecio(p.precio, p.moneda)}</div>
        <div class="fila">
          <label for="cant-${p.id}">Cantidad</label>
          <select id="cant-${p.id}">${[1,2,3,4,5].map((n) => `<option>${n}</option>`).join("")}</select>
        </div>
        <button class="boton boton-mp">🛒 Agregar al carrito</button>`;
      tarjeta.querySelector("h3").textContent = p.nombre;
      tarjeta.querySelector("p").textContent = p.descripcion;
      const boton = tarjeta.querySelector("button");
      boton.addEventListener("click", () => {
        const cantidad = parseInt(document.getElementById(`cant-${p.id}`).value, 10);
        agregarAlCarrito(p.id, cantidad);
        boton.textContent = "✅ Agregado";
        setTimeout(() => { boton.textContent = "🛒 Agregar al carrito"; }, 1200);
      });
      lista.appendChild(tarjeta);
    }
    dibujarCarrito();
  } catch {
    lista.innerHTML = '<p class="cargando">No se pudieron cargar los productos. ¿Está prendido Apache en XAMPP?</p>';
  }
}

iniciar();
