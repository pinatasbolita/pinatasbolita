        </main>
    </div>
</div>

<script>
    function toggleSidebar() {
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebar-overlay');
        sidebar.classList.toggle('-translate-x-full');
        overlay.classList.toggle('hidden');
    }
</script>

<script>
    function actualizarReloj() {
        var el = document.getElementById("reloj-vivo");
        if (!el) return;
        var ahora = new Date();
        var h = String(ahora.getHours()).padStart(2, "0");
        var m = String(ahora.getMinutes()).padStart(2, "0");
        var s = String(ahora.getSeconds()).padStart(2, "0");
        el.textContent = h + ":" + m + ":" + s;
    }
    if (document.getElementById("reloj-vivo")) {
        setInterval(actualizarReloj, 1000);
    }
</script>
<script>
function recargarManteniendoEstado(extraParams) {
    try {
        var url = new URL(window.location.href);
        if (extraParams) {
            var p = new URLSearchParams(extraParams);
            p.forEach(function(v, k) { url.searchParams.set(k, v); });
        }
        sessionStorage.setItem('admin_scroll_y', String(window.scrollY));
        sessionStorage.setItem('admin_scroll_url', url.pathname + url.search);
        window.location.href = url.toString();
    } catch (e) {
        window.location.reload();
    }
}
(function() {
    try {
        var y = sessionStorage.getItem('admin_scroll_y');
        var u = sessionStorage.getItem('admin_scroll_url');
        if (y !== null && u) {
            var uPath = u.split('?')[0];
            var uMod  = (u.match(/[?&]modulo=([^&]*)/) || [])[1] || '';
            var cPath = window.location.pathname;
            var cMod  = (new URLSearchParams(window.location.search)).get('modulo') || '';
            if (uPath === cPath && uMod === cMod) {
                window.scrollTo(0, parseInt(y, 10) || 0);
            }
        }
        sessionStorage.removeItem('admin_scroll_y');
        sessionStorage.removeItem('admin_scroll_url');
    } catch (e) {}
})();
</script>
<script>
// admin_submit_listener: guarda scroll antes de cualquier POST de formulario
document.addEventListener('submit', function() {
    try {
        sessionStorage.setItem('admin_scroll_y', String(window.scrollY));
        sessionStorage.setItem('admin_scroll_url', window.location.pathname + window.location.search);
    } catch (e) {}
}, true);
</script>
<script>
// admin_tachecito_buscar: agrega boton ✕ a todos los input[name="buscar"]
(function() {
    function inyectar() {
        document.querySelectorAll('input[name="buscar"]').forEach(function(input) {
            if (input.dataset.tachecito === '1') return;

            // Envolver en wrapper relativo
            var wrapper = document.createElement('div');
            wrapper.style.cssText = 'position:relative; width:100%;';
            input.parentNode.insertBefore(wrapper, input);
            wrapper.appendChild(input);

            // Espacio a la derecha del input para el boton
            var pr = parseInt(getComputedStyle(input).paddingRight, 10) || 12;
            input.style.paddingRight = (pr + 24) + 'px';

            // Boton
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.innerHTML = '\u2715';
            btn.title = 'Limpiar búsqueda';
            btn.setAttribute('aria-label', 'Limpiar búsqueda');
            btn.style.cssText =
                'position:absolute; right:6px; top:50%; transform:translateY(-50%);' +
                'width:22px; height:22px; border:0; border-radius:50%;' +
                'background:#e2e8f0; color:#64748b; font-size:11px; line-height:1;' +
                'cursor:pointer; display:none; align-items:center; justify-content:center;' +
                'padding:0; transition:background .15s, color .15s;';

            function actualizar() {
                btn.style.display = input.value.trim() !== '' ? 'flex' : 'none';
            }
            actualizar();

            input.addEventListener('input', actualizar);
            input.addEventListener('change', actualizar);

            btn.addEventListener('mouseenter', function() {
                btn.style.background = '#cbd5e1'; btn.style.color = '#1e293b';
            });
            btn.addEventListener('mouseleave', function() {
                btn.style.background = '#e2e8f0'; btn.style.color = '#64748b';
            });

            function limpiarYBuscar() {
                input.value = '';
                actualizar();
                var form = input.closest('form');
                if (form) {
                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                } else {
                    input.focus();
                }
            }

            btn.addEventListener('click', limpiarYBuscar);
            input.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && input.value !== '') {
                    e.preventDefault();
                    limpiarYBuscar();
                }
            });

            input.dataset.tachecito = '1';
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', inyectar);
    } else {
        inyectar();
    }
})();
</script>
<div id="cmdk-overlay" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(15,23,42,0.6);align-items:flex-start;justify-content:center;padding-top:10vh;">
  <div style="width:min(640px,92vw);background:#fff;border-radius:16px;box-shadow:0 25px 80px rgba(0,0,0,0.4);overflow:hidden;display:flex;flex-direction:column;max-height:70vh;">
    <div style="display:flex;align-items:center;padding:14px 16px;border-bottom:1px solid #e2e8f0;gap:10px;">
      <i class="fa-solid fa-magnifying-glass" style="color:#94a3b8;"></i>
      <input id="cmdk-input" type="text" placeholder="Buscar productos, clientes, folios, empleados... (Ctrl+K)" autocomplete="off" oninput="window.cmdkOnInput&&window.cmdkOnInput()" onkeydown="window.cmdkOnKey&&window.cmdkOnKey(event)" style="flex:1;border:0;outline:none;font-size:15px;padding:4px 0;color:#0f172a;">
      <button type="button" id="cmdk-mic" onclick="window.cmdkMic&&window.cmdkMic(this)" title="Buscar por voz" style="width:28px;height:28px;border:0;border-radius:50%;background:#f1f5f9;color:#64748b;cursor:pointer;font-size:12px;">&#127908;</button>
      <kbd style="font-size:10px;padding:2px 6px;background:#f1f5f9;border-radius:4px;color:#64748b;">ESC</kbd>
    </div>
    <div id="cmdk-results" style="overflow-y:auto;max-height:55vh;padding:6px;"></div>
    <div style="padding:8px 14px;border-top:1px solid #f1f5f9;display:flex;justify-content:space-between;font-size:11px;color:#94a3b8;">
      <span>Arriba/Abajo navegar - Enter abrir</span>
      <span id="cmdk-count"></span>
    </div>
  </div>
</div>
<script>
(function(){
  console.log('[CMDK] script cargado');
  var overlay = document.getElementById('cmdk-overlay');
  var input = document.getElementById('cmdk-input');
  var results = document.getElementById('cmdk-results');
  var count = document.getElementById('cmdk-count');
  var micBtn = document.getElementById('cmdk-mic');
  var items = [];
  var activeIndex = -1;
  var timer = null;

  var comandos = [
    {tipo:'cmd',titulo:'> Inicio',subtitulo:'Navegacion',url:'index.php?modulo=inicio'},
    {tipo:'cmd',titulo:'> Ventas',subtitulo:'Navegacion',url:'index.php?modulo=ventas'},
    {tipo:'cmd',titulo:'> Inventario',subtitulo:'Navegacion',url:'index.php?modulo=inventario'},
    {tipo:'cmd',titulo:'> Producción',subtitulo:'Navegacion',url:'index.php?modulo=produccion'},
    {tipo:'cmd',titulo:'> Materiales',subtitulo:'Navegacion',url:'index.php?modulo=materiales'},
    {tipo:'cmd',titulo:'> Clientes',subtitulo:'Navegacion',url:'index.php?modulo=clientes'},
    {tipo:'cmd',titulo:'> Empleados',subtitulo:'Navegacion',url:'index.php?modulo=empleados'},
    {tipo:'cmd',titulo:'> Compras',subtitulo:'Navegacion',url:'index.php?modulo=compras'},
    {tipo:'cmd',titulo:'> Auditoría',subtitulo:'Navegacion',url:'index.php?modulo=auditoria'}
  ];

  function icono(t){
    var m = {producto:'<i class="fa-solid fa-cube" style="color:#ec4899;"></i>',cliente:'<i class="fa-solid fa-user" style="color:#0ea5e9;"></i>',venta:'<i class="fa-solid fa-receipt" style="color:#22c55e;"></i>',empleado:'<i class="fa-solid fa-id-badge" style="color:#a855f7;"></i>',material:'<i class="fa-solid fa-boxes-stacked" style="color:#f59e0b;"></i>',cmd:'<i class="fa-solid fa-arrow-right" style="color:#64748b;"></i>'};
    return m[t] || '<i class="fa-solid fa-circle" style="color:#cbd5e1;"></i>';
  }
  function esc(s){ return String(s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); }

  function render(lista){
    console.log('[CMDK] render:', lista.length, 'items');
    items = lista;
    activeIndex = lista.length ? 0 : -1;
    if (!lista.length){
      results.innerHTML = '<div style="padding:24px;text-align:center;color:#94a3b8;font-size:13px;">Sin resultados</div>';
      count.textContent = '';
      return;
    }
    var html = '';
    lista.forEach(function(it, i){
      html += '<div class="cmdk-item" data-index="'+i+'" style="display:flex;align-items:center;gap:12px;padding:10px 12px;border-radius:8px;cursor:pointer;'+(i===0?'background:#f1f5f9;':'')+'">'
        + '<div style="width:32px;height:32px;display:flex;align-items:center;justify-content:center;background:#f8fafc;border-radius:8px;">'+icono(it.tipo)+'</div>'
        + '<div style="flex:1;min-width:0;"><div style="font-weight:700;color:#0f172a;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">'+esc(it.titulo)+'</div><div style="color:#64748b;font-size:11px;">'+esc(it.subtitulo||'')+'</div></div>'
        + '<div style="font-size:10px;color:#94a3b8;text-transform:uppercase;font-weight:700;">'+it.tipo+'</div></div>';
    });
    results.innerHTML = html;
    count.textContent = lista.length + ' resultado' + (lista.length===1?'':'s');
    results.querySelectorAll('.cmdk-item').forEach(function(el){
      el.addEventListener('click', function(){ var i = parseInt(el.dataset.index,10); if (items[i]) window.location.href = items[i].url; });
    });
  }

  function setActive(i){
    var els = results.querySelectorAll('.cmdk-item');
    if (!els.length) return;
    if (i < 0) i = els.length - 1;
    if (i >= els.length) i = 0;
    els.forEach(function(el, k){ el.style.background = (k === i) ? '#f1f5f9' : 'transparent'; });
    activeIndex = i;
    els[i].scrollIntoView({block:'nearest'});
  }

  window.cmdkOnInput = function(){
    var q = (input.value || '').trim();
    console.log('[CMDK] input:', q);
    clearTimeout(timer);
    if (q.length < 2){
      results.innerHTML = '<div style="padding:24px;text-align:center;color:#94a3b8;font-size:13px;">Escribe al menos 2 caracteres...</div>';
      count.textContent = '';
      return;
    }
    if (q.charAt(0) === '>'){
      var filtrados = comandos.filter(function(c){ return c.titulo.toLowerCase().indexOf(q.toLowerCase()) !== -1; });
      render(filtrados);
      return;
    }
    timer = setTimeout(function(){
      console.log('[CMDK] fetch:', q);
      fetch('/buscar_global.php?q=' + encodeURIComponent(q))
        .then(function(r){ return r.json(); })
        .then(function(d){ console.log('[CMDK] got:', d); render(d.resultados || []); })
        .catch(function(err){ console.error('[CMDK] fetch error:', err); render([]); });
    }, 180);
  };

  window.cmdkOnKey = function(e){
    if (e.key === 'ArrowDown'){ e.preventDefault(); setActive(activeIndex + 1); }
    else if (e.key === 'ArrowUp'){ e.preventDefault(); setActive(activeIndex - 1); }
    else if (e.key === 'Enter'){ e.preventDefault(); if (items[activeIndex]) window.location.href = items[activeIndex].url; }
    else if (e.key === 'Escape'){ cerrar(); }
  };

  window.cmdkMic = function(btn){
    var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SR){ alert('Tu navegador no soporta búsqueda por voz.'); return; }
    var r = new SR();
    r.lang='es-MX'; r.continuous=false; r.interimResults=false;
    btn.style.background='#ef4444'; btn.style.color='#fff';
    r.onresult = function(e){ input.value = e.results[0][0].transcript; window.cmdkOnInput(); btn.style.background='#f1f5f9'; btn.style.color='#64748b'; };
    r.onerror = r.onend = function(){ btn.style.background='#f1f5f9'; btn.style.color='#64748b'; };
    r.start();
  };

  function abrir(){
    overlay.style.display = 'flex';
    document.body.style.overflow = 'hidden';
    setTimeout(function(){ input.focus(); input.select(); }, 40);
  }
  function cerrar(){
    overlay.style.display = 'none';
    document.body.style.overflow = '';
    input.value = '';
    results.innerHTML = '';
    items = [];
  }

  document.addEventListener('keydown', function(e){
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k'){
      e.preventDefault();
      overlay.style.display === 'flex' ? cerrar() : abrir();
    }
    if (e.key === 'Escape' && overlay.style.display === 'flex') cerrar();
  });

  overlay.addEventListener('click', function(e){ if (e.target === overlay) cerrar(); });
  console.log('[CMDK] listo');
})();
</script>

<script id="pbGlobalEscModalHandler">
document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if (document.querySelector('.swal2-container')) return;

    const candidatos = Array.from(document.querySelectorAll(
        '[role="dialog"], [id*="modal" i], .fixed.inset-0'
    )).filter(el => {
        if (el.id === 'cmdk-overlay' || el.classList.contains('hidden')) return false;
        const st = window.getComputedStyle(el);
        if (st.display === 'none' || st.visibility === 'hidden' || parseFloat(st.opacity) === 0) return false;
        const esOverlay = st.position === 'fixed' && (el.classList.contains('inset-0') || /modal/i.test(el.id) || el.getAttribute('role') === 'dialog');
        return esOverlay && el.getBoundingClientRect().width > 0 && el.getBoundingClientRect().height > 0;
    });

    if (!candidatos.length) return;

    candidatos.sort((a, b) => (parseInt(window.getComputedStyle(a).zIndex, 10) || 0) - (parseInt(window.getComputedStyle(b).zIndex, 10) || 0));
    const topModal = candidatos[candidatos.length - 1];

    const botones = Array.from(topModal.querySelectorAll('button, [role="button"]'));
    const btnCerrar =
        botones.find(b => /cerrar|close/i.test(b.getAttribute('onclick') || '')) ||
        botones.find(b => /^(cerrar|×|✕|x)$/i.test((b.textContent || '').trim())) ||
        botones.find(b => b.querySelector('.fa-times, .fa-xmark'));

    e.preventDefault();
    if (btnCerrar) {
        btnCerrar.click();
    } else {
        topModal.classList.add('hidden');
    }
}, true);
</script>
</body>
</html>
