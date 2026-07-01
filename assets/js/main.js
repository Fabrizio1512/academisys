// BUSCADOR AJAX DE USUARIOS 
function buscarUsuario(query) {
    clearTimeout(window._searchTimer);
    window._searchTimer = setTimeout(() => {
        fetch('../../ajax/buscar_usuario.php?q=' + encodeURIComponent(query))
            .then(res => res.text())
            .then(html => {
                const tabla = document.getElementById('tabla-usuarios');
                if (tabla) tabla.innerHTML = html;
            });
    }, 300);
}

//  TOGGLE PARA ASIGNAR ROL
function toggleRol(id) {
    const div = document.getElementById('asignar-' + id);
    if (div) {
        div.style.display = div.style.display === 'none' ? 'block' : 'none';
    }
}

//  FILTRO LOCAL DE TABLAS 
function filtrar(query, selector) {
    selector = selector || '.fila-filtrable';
    query = query.toLowerCase();
    document.querySelectorAll(selector).forEach(fila => {
        fila.style.display = fila.textContent.toLowerCase().includes(query) ? '' : 'none';
    });
}

//  TOGGLE EXPAND DE DOCENTES 
function toggleAlumnos(id, btn) {
    const fila = document.getElementById('expand-' + id);
    if (!fila) return;
    const abierto = fila.classList.toggle('abierto');
    btn.textContent = abierto ? '▲ Ocultar' : '▼ Ver alumnos';
}

//  FILTRO DE ALUMNOS EN EXPAND
function filtrarAlumnos(input, id) {
    const query = input.value.toLowerCase();
    document.querySelectorAll('#alumnos-' + id + ' .fila-alumno').forEach(fila => {
        fila.style.display = fila.textContent.toLowerCase().includes(query) ? '' : 'none';
    });
}

//  FILTRO DE DOCENTES 
function filtrarDocentes(query) {
    query = query.toLowerCase();
    document.querySelectorAll('.fila-docente').forEach(fila => {
        const texto = fila.textContent.toLowerCase();
        const siguiente = fila.nextElementSibling;
        const visible = texto.includes(query);
        fila.style.display = visible ? '' : 'none';
        if (siguiente && siguiente.classList.contains('expand-row')) {
            siguiente.style.display = visible ? '' : 'none';
        }
    });
}