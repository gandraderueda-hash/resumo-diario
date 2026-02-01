let lojaSelecionada = "";
let diaSelecionado = null;            // dia da tabela (YYYY-MM-DD)
let periodoSelecionado = "MES_ATUAL"; // ONTEM | MES_ATUAL | MES_ANTERIOR | PERSONALIZADO

let chartOuro = null;
let chartDiamante = null;

const $ = (id) => document.getElementById(id);

function fmtBRL(v){
  return Number(v || 0).toLocaleString("pt-BR", { style:"currency", currency:"BRL" });
}
function fmtInt(v){
  return Number(v || 0).toLocaleString("pt-BR");
}
function clamp(v, min, max){ return Math.max(min, Math.min(max, v)); }

// YYYY-MM-DD -> DD/MM/YYYY
function fmtDataBR(iso){
  if (!iso || typeof iso !== "string") return "—";
  const [y,m,d] = iso.slice(0,10).split("-");
  return `${d}/${m}/${y}`;
}

function isoFromParts(y, m, d){
  return `${String(y).padStart(4,'0')}-${String(m).padStart(2,'0')}-${String(d).padStart(2,'0')}`;
}

// adiciona/subtrai meses mantendo no dia 01
function addMonthsFirstDay(isoFirstDay, delta){
  const d = new Date(isoFirstDay + "T00:00:00");
  d.setMonth(d.getMonth() + delta);
  d.setDate(1);
  return d.toISOString().slice(0,10);
}

/**
 * Meta referência (mês comercial):
 * - se DIA(fim) >= 26 -> meta do MÊS SEGUINTE (01 do próximo mês)
 * - se DIA(fim) <= 25 -> meta do MÊS ATUAL (01 do mês atual)
 */
function metaRefISO(fimISO){
  const d = new Date(fimISO + "T00:00:00");
  const day = d.getDate();
  const y = d.getFullYear();
  const m = d.getMonth() + 1;

  if (day >= 26) {
    const dt = new Date(y, m, 1); // primeiro dia do próximo mês
    return dt.toISOString().slice(0,10);
  }
  return isoFromParts(y, m, 1);
}

/**
 * Período comercial de uma metaRef (01/MM/YYYY):
 * período = 26/(mês anterior) -> 25/(mês da metaRef)
 */
function periodoComercialFromMetaRef(metaRef){
  const d = new Date(metaRef + "T00:00:00"); // 01/MM
  const y = d.getFullYear();
  const m0 = d.getMonth(); // 0-based

  const inicio = new Date(y, m0 - 1, 26); // mês anterior, dia 26
  const fim = new Date(y, m0, 25);        // mês da metaRef, dia 25

  return {
    inicio: inicio.toISOString().slice(0,10),
    fim: fim.toISOString().slice(0,10)
  };
}

function setActiveLojaChip(){
  document.querySelectorAll(".btn-loja").forEach(btn=>{
    btn.classList.toggle("active", btn.dataset.loja === lojaSelecionada);
  });
}

function setActivePeriodoButtons(){
  ["btnOntem","btnMesAtual","btnMesAnterior"].forEach(id=>{
    const el = document.getElementById(id);
    if (el) el.classList.remove("active");
  });

  if (periodoSelecionado === "ONTEM") document.getElementById("btnOntem")?.classList.add("active");
  if (periodoSelecionado === "MES_ATUAL") document.getElementById("btnMesAtual")?.classList.add("active");
  if (periodoSelecionado === "MES_ANTERIOR") document.getElementById("btnMesAnterior")?.classList.add("active");
}

function destroyChart(ch){
  if (ch) ch.destroy();
  return null;
}

function drawHalfGauge(canvasId, percent){
  const ctx = $(canvasId);
  const p = clamp(Number(percent || 0), 0, 100);

  return new Chart(ctx, {
    type: "doughnut",
    data: { datasets: [{ data: [p, 100 - p], borderWidth: 0, hoverOffset: 0 }] },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      circumference: 180,
      rotation: 270,
      cutout: "76%",
      plugins: { legend: { display:false }, tooltip:{ enabled:false } }
    }
  });
}

function buildResumoURL(inicio, fim){
  const p = new URLSearchParams();
  if (inicio) p.set("inicio", inicio);
  if (fim) p.set("fim", fim);
  if (lojaSelecionada) p.set("loja", lojaSelecionada);
  return `../api/resumo.php?${p.toString()}`;
}

function buildTabelaURL(dia){
  const p = new URLSearchParams();
  if (dia) p.set("dia", dia);
  if (lojaSelecionada) p.set("loja", lojaSelecionada);
  return `../api/tabela_dia.php?${p.toString()}`;
}

async function getUltimoDiaComDados(){
  // tabela_dia.php sem dia => dia_usado = MAX(data)
  const res = await fetch(buildTabelaURL(null));
  const payload = await res.json();
  return payload.dia_usado; // YYYY-MM-DD
}

async function carregarResumo(inicio, fim){
  const res = await fetch(buildResumoURL(inicio, fim));
  const d = await res.json();

  const periodoTxt = `${fmtDataBR(d.inicio_usado)} → ${fmtDataBR(d.fim_usado)}`;

  $("infoTopo").innerText = `Período: ${periodoTxt} | Loja: ${d.loja_usada}`;
  $("hintData").innerText = `Mês comercial: ${periodoTxt}`;

  $("kpiPeriodo").innerText = periodoTxt;
  $("kpiMix").innerText = `Qtd: ${fmtInt(d.total_quantidade)} • Opp: ${fmtInt(d.total_oportunidades)}`;

  $("acumulado").innerText = fmtBRL(d.acumulado_periodo);

  const atingOuro = Number(d.acumulado_periodo || 0) - Number(d.meta_ouro || 0);
  $("atingOuro").innerText = fmtBRL(atingOuro);
  $("atingOuro").style.color = (atingOuro < 0) ? "#b42318" : "#067647";

  $("percOuro").innerText = `${Number(d.perc_meta_ouro || 0).toFixed(2)}%`;
  $("ticket").innerText = fmtBRL(d.ticket_medio);
  $("vendas").innerText = fmtInt(d.total_vendas);

  $("textoOuro").innerText = `${fmtBRL(d.acumulado_periodo)} / ${fmtBRL(d.meta_ouro)}`;
  $("textoDiamante").innerText = `${fmtBRL(d.acumulado_periodo)} / ${fmtBRL(d.meta_diamante)}`;
  $("textoOuroSmall").innerText = `Meta: ${fmtBRL(d.meta_ouro)}`;

  $("gaugeOuroPct").innerText = `${Number(d.perc_meta_ouro || 0).toFixed(1)}%`;
  $("gaugeDiamantePct").innerText = `${Number(d.perc_meta_diamante || 0).toFixed(1)}%`;

  // inputs ISO (type="date")
  $("inicio").value = d.inicio_usado;
  $("fim").value = d.fim_usado;

  requestAnimationFrame(() => {
    chartOuro = destroyChart(chartOuro);
    chartDiamante = destroyChart(chartDiamante);
    chartOuro = drawHalfGauge("gaugeOuro", d.perc_meta_ouro);
    chartDiamante = drawHalfGauge("gaugeDiamante", d.perc_meta_diamante);
  });

  return d;
}

async function carregarTabela(diaISO){
  const res = await fetch(buildTabelaURL(diaISO));
  const payload = await res.json();

  const rows = payload.rows || [];
  $("tituloTabela").innerText = `Detalhamento do dia: ${fmtDataBR(payload.dia_usado)}`;
  $("subTabela").innerText = `Loja: ${payload.loja_usada}`;

  const tbody = $("tbodyTabela");
  tbody.innerHTML = "";

  let tValor = 0, tQtd = 0, tVendas = 0, tOpp = 0, tMeta = 0;

  rows.forEach(r=>{
    const valor = Number(r.Valor || 0);
    const meta = Number(r.MetaDiaria || 0);
    const perc = Number(r.PercMetaDia || 0);

    tValor += valor;
    tQtd   += Number(r.Quantidade || 0);
    tVendas+= Number(r.Vendas || 0);
    tOpp   += Number(r.Oportunidades || 0);
    tMeta  += meta;

    tbody.innerHTML += `
      <tr>
        <td><span class="fw-bold">${r.Loja}</span></td>
        <td class="text-end">${fmtBRL(valor)}</td>
        <td class="text-end">${fmtInt(r.Quantidade)}</td>
        <td class="text-end">${fmtInt(r.Vendas)}</td>
        <td class="text-end">${fmtInt(r.Oportunidades)}</td>
        <td class="text-end">${fmtBRL(meta)}</td>
        <td class="text-end">${perc.toFixed(2)}%</td>
      </tr>
    `;
  });

  const percTotal = tMeta > 0 ? (tValor / tMeta) * 100 : 0;

  tbody.innerHTML += `
    <tr class="row-total">
      <td>Total</td>
      <td class="text-end">${fmtBRL(tValor)}</td>
      <td class="text-end">${fmtInt(tQtd)}</td>
      <td class="text-end">${fmtInt(tVendas)}</td>
      <td class="text-end">${fmtInt(tOpp)}</td>
      <td class="text-end">${fmtBRL(tMeta)}</td>
      <td class="text-end">${percTotal.toFixed(2)}%</td>
    </tr>
  `;
}

async function carregarTudo(){
  setActiveLojaChip();
  setActivePeriodoButtons();

  const ini = $("inicio").value || null;
  const fim = $("fim").value || null;

  const resumo = await carregarResumo(ini, fim);

  const diaTabela = diaSelecionado ? diaSelecionado : resumo.fim_usado;
  await carregarTabela(diaTabela);
}

document.addEventListener("DOMContentLoaded", () => {
  // Lojas
  document.querySelectorAll(".btn-loja").forEach(btn=>{
    btn.addEventListener("click", ()=>{
      lojaSelecionada = btn.dataset.loja;
      carregarTudo();
    });
  });

  // Aplicar manual
  $("btnAplicar").addEventListener("click", ()=>{
    periodoSelecionado = "PERSONALIZADO";
    diaSelecionado = null;
    carregarTudo();
  });

  // ONTEM (último dia com dados)
  $("btnOntem").addEventListener("click", async ()=>{
    periodoSelecionado = "ONTEM";

    const ultimoDia = await getUltimoDiaComDados();
    diaSelecionado = ultimoDia; // tabela

    // Período comercial do mês atual, acumulado até "ultimoDia"
    const metaRef = metaRefISO(ultimoDia);
    const periodo = periodoComercialFromMetaRef(metaRef);

    $("inicio").value = periodo.inicio;
    $("fim").value = ultimoDia;

    carregarTudo();
  });

  // MÊS ATUAL (mês comercial até último dia com dados)
  $("btnMesAtual").addEventListener("click", async ()=>{
    periodoSelecionado = "MES_ATUAL";
    diaSelecionado = null;

    const ultimoDia = await getUltimoDiaComDados();

    const metaRef = metaRefISO(ultimoDia);
    const periodo = periodoComercialFromMetaRef(metaRef);

    $("inicio").value = periodo.inicio;
    $("fim").value = ultimoDia;

    carregarTudo();
  });

  // ✅ MÊS ANTERIOR (mês comercial anterior fechado 26 -> 25)
  $("btnMesAnterior").addEventListener("click", async ()=>{
    periodoSelecionado = "MES_ANTERIOR";
    diaSelecionado = null;

    const ultimoDia = await getUltimoDiaComDados();

    // metaRef do mês atual
    const metaAtualRef = metaRefISO(ultimoDia);          // 01/MM
    // metaRef do mês anterior
    const metaAnteriorRef = addMonthsFirstDay(metaAtualRef, -1);

    // período comercial fechado do mês anterior
    const periodoAnterior = periodoComercialFromMetaRef(metaAnteriorRef);

    $("inicio").value = periodoAnterior.inicio;
    $("fim").value = periodoAnterior.fim;

    // tabela no fim do período (25)
    diaSelecionado = periodoAnterior.fim;

    carregarTudo();
  });

  // Inicial
  $("btnMesAtual").click();
});
