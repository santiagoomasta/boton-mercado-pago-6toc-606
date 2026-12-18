// Textos y colores de cada estado de pago de Mercado Pago.
// Lo usan resultado.html, ventas.html (vendedor) e historial.html (comprador).

const ESTADOS = {
  approved:     { texto: "Aprobado",   clase: "chip-ok",    icono: "✅" },
  authorized:   { texto: "Autorizado", clase: "chip-ok",    icono: "✅" },
  pending:      { texto: "Pendiente",  clase: "chip-pend",  icono: "⏳" },
  in_process:   { texto: "Pendiente",  clase: "chip-pend",  icono: "⏳" },
  rejected:     { texto: "Rechazado",  clase: "chip-error", icono: "❌" },
  cancelled:    { texto: "Cancelado",  clase: "chip-error", icono: "❌" },
  refunded:     { texto: "Devuelto",   clase: "chip-gris",  icono: "↩️" },
  charged_back: { texto: "Contracargo", clase: "chip-gris", icono: "↩️" },
};

// Motivo del estado (status_detail), explicado simple
const DETALLES = {
  accredited: "Pago acreditado",
  pending_contingency: "En revisión: Mercado Pago lo está procesando",
  pending_review_manual: "En revisión manual",
  pending_waiting_payment: "Esperando que se pague",
  pending_waiting_transfer: "Esperando la transferencia",
  cc_rejected_other_reason: "Rechazado por la tarjeta",
  cc_rejected_call_for_authorize: "Rechazado: hay que autorizarlo con el banco",
  cc_rejected_insufficient_amount: "Rechazado: fondos insuficientes",
  cc_rejected_bad_filled_security_code: "Rechazado: código de seguridad incorrecto",
  cc_rejected_bad_filled_date: "Rechazado: fecha de vencimiento incorrecta",
  cc_rejected_bad_filled_other: "Rechazado: error en los datos de la tarjeta",
  cc_rejected_high_risk: "Rechazado por seguridad",
  cc_rejected_duplicated_payment: "Rechazado: pago duplicado",
};

function grupoEstado(estado) {
  if (estado === "approved" || estado === "authorized") return "aprobado";
  if (estado === "pending" || estado === "in_process") return "pendiente";
  return "rechazado";
}

function chipEstado(estado) {
  const e = ESTADOS[estado] || { texto: estado || "Desconocido", clase: "chip-gris", icono: "•" };
  const chip = document.createElement("span");
  chip.className = `chip ${e.clase}`;
  chip.textContent = `${e.icono} ${e.texto}`;
  return chip;
}

function textoDetalle(detalle) {
  return DETALLES[detalle] || detalle || "";
}

// Historial del comprador: guardamos en el navegador los números de pago de sus compras
function guardarMiCompra(idPago) {
  try {
    const ids = JSON.parse(localStorage.getItem("misCompras") || "[]");
    if (!ids.includes(String(idPago))) ids.unshift(String(idPago));
    localStorage.setItem("misCompras", JSON.stringify(ids.slice(0, 100)));
  } catch {}
}

function leerMisCompras() {
  try { return JSON.parse(localStorage.getItem("misCompras") || "[]"); } catch { return []; }
}

// Medio de pago (payment_method_id), con nombre legible
const MEDIOS = {
  account_money: "Dinero en cuenta",
  master: "Mastercard crédito",
  visa: "Visa crédito",
  amex: "American Express",
  debmaster: "Mastercard débito",
  debvisa: "Visa débito",
  naranja: "Naranja",
  cabal: "Cabal",
  maestro: "Maestro",
};

function textoMedio(medio, titular) {
  const nombre = MEDIOS[medio] || medio || "-";
  return titular ? `${nombre} · titular ${titular}` : nombre;
}

