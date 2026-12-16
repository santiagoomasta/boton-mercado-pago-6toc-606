const formatoPrecio = (n, moneda = "ARS") =>
  new Intl.NumberFormat("es-AR", { style: "currency", currency: moneda, maximumFractionDigits: 0 }).format(n);

function mostrarAviso(texto, esError = false) {
  const aviso = document.getElementById("aviso");
  aviso.textContent = texto;
  aviso.classList.toggle("error", esError);
  aviso.classList.remove("oculto");
  aviso.scrollIntoView({ behavior: "smooth", block: "center" });
}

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
      <p>Completá el pago en la pestaña de Mercado Pago. Cuando se apruebe, acá aparece tu comprobante solo.</p>
      <a class="boton boton-mp" target="_blank" rel="noopener">Abrir Mercado Pago de nuevo</a>
      <button class="espera-cancelar" type="button">Cancelar</button>
    </div>`;
  caja.querySelector("a").href = url;
  return caja;
}

// Pregunta a Mercado Pago cada 3 segundos si ya se pagó; cuando sí, muestra el comprobante
async function esperarPago(ref, idProducto, url, pestana) {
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
    if (b && b.encontrado && b.estado !== "in_process" && b.estado !== "pending") {
      try { pestana && pestana.close(); } catch {}
      try { localStorage.removeItem("pagoPendiente"); } catch {}
      const estado = b.estado === "approved" ? "aprobado" : "rechazado";
      window.location.href = `resultado.html?estado=${estado}&producto=${encodeURIComponent(idProducto)}&payment_id=${b.id}`;
      return true;
    }
    await new Promise((ok) => setTimeout(ok, 3000));
  }
  return false;
}

async function comprar(id, boton) {
  const cantidad = document.getElementById(`cant-${id}`).value;
  const textoOriginal = boton.innerHTML;
  boton.disabled = true;
  boton.textContent = "Conectando con Mercado Pago…";
  // Abrimos la pestaña ya (si no, el navegador la bloquea como popup)
  const pestana = window.open("about:blank", "_blank");
  try {
    const r = await fetch("api/crear-pago.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ id, cantidad }),
    });
    const datos = await r.json();
    if (!r.ok || !datos.url) throw new Error(datos.error || "No se pudo crear el pago");

    // Guardamos la compra pendiente, por si el pago se hace en esta misma pestaña
    try { localStorage.setItem("pagoPendiente", JSON.stringify({ ref: datos.referencia, id, url: datos.url })); } catch {}

    if (!pestana) { window.location.href = datos.url; return; } // pestaña bloqueada: vamos en esta
    pestana.location.href = datos.url; // Checkout Pro en otra pestaña
    await esperarPago(datos.referencia, id, datos.url, pestana);
  } catch (e) {
    if (pestana) pestana.close();
    mostrarAviso(e.message, true);
  }
  boton.disabled = false;
  boton.innerHTML = textoOriginal;
}

async function iniciar() {
  document.getElementById("anio").textContent = new Date().getFullYear();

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
    const productos = await fetch("api/productos.php").then((r) => r.json());
    lista.innerHTML = "";
    for (const p of productos) {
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
        <button class="boton boton-mp">Pagar con Mercado Pago</button>`;
      tarjeta.querySelector("h3").textContent = p.nombre;
      tarjeta.querySelector("p").textContent = p.descripcion;
      const boton = tarjeta.querySelector("button");
      boton.addEventListener("click", () => comprar(p.id, boton));
      lista.appendChild(tarjeta);
    }
  } catch {
    lista.innerHTML = '<p class="cargando">No se pudieron cargar los productos. ¿Está prendido Apache en XAMPP?</p>';
  }
}

iniciar();
