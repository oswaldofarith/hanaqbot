/**
 * Hanaq Bot — módulo SEO (admin).
 *
 * - Caja "SEO — Hanaq Bot" del editor: contadores, vista previa de Google,
 *   generación con IA, propuesta de descripción y análisis en vivo.
 * - Pestaña SEO: proceso en lote y selector de imágenes de la biblioteca.
 *
 * Funciona con el editor clásico (productos de WooCommerce) y con el de bloques.
 */
(function () {
    'use strict';

    var cfg = window.hanaqbotSeo || {};
    var t = cfg.i18n || {};

    function $(id) { return document.getElementById(id); }

    /** POST a admin-ajax.php; resuelve con {ok, data, status}. */
    function ajax(accion, datos) {
        var body = new FormData();
        body.append('action', accion);
        body.append('nonce', cfg.nonce || '');
        Object.keys(datos || {}).forEach(function (k) {
            if (datos[k] !== undefined && datos[k] !== null) { body.append(k, datos[k]); }
        });
        return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) {
                return r.json().catch(function () { return null; }).then(function (json) {
                    return {
                        ok: !!(json && json.success),
                        data: json && json.data ? json.data : {},
                        status: r.status
                    };
                });
            });
    }

    function mensajeError(res) {
        return (res && res.data && res.data.mensaje) ? res.data.mensaje : (t.errorRed || 'Error');
    }

    // =====================================================================
    // ADAPTADOR DEL EDITOR (clásico o de bloques)
    // =====================================================================
    var editor = {
        bloques: function () {
            return document.body.classList.contains('block-editor-page') &&
                !!(window.wp && wp.data && wp.data.select('core/editor'));
        },
        attr: function (nombre) {
            return wp.data.select('core/editor').getEditedPostAttribute(nombre) || '';
        },
        tiny: function (id) {
            if (!window.tinymce) { return null; }
            var ed = window.tinymce.get(id);
            return (ed && !ed.isHidden()) ? ed : null;
        },
        titulo: function () {
            if (this.bloques()) { return this.attr('title'); }
            var el = $('title');
            return el ? el.value : '';
        },
        slug: function () {
            if (this.bloques()) { return this.attr('slug'); }
            var el = $('post_name') || $('editable-post-name-full');
            return el ? (el.value !== undefined ? el.value : el.textContent) : '';
        },
        contenido: function () {
            if (this.bloques()) { return wp.data.select('core/editor').getEditedPostContent(); }
            var ed = this.tiny('content');
            if (ed) { return ed.getContent(); }
            var el = $('content');
            return el ? el.value : '';
        },
        extracto: function () {
            if (this.bloques()) { return this.attr('excerpt'); }
            var ed = this.tiny('excerpt');
            if (ed) { return ed.getContent(); }
            var el = $('excerpt');
            return el ? el.value : '';
        },
        ponerContenido: function (html) {
            if (this.bloques()) {
                var bloques = wp.blocks.rawHandler({ HTML: html });
                var d = wp.data.dispatch('core/editor');
                if (d.resetEditorBlocks) { d.resetEditorBlocks(bloques); }
                else { wp.data.dispatch('core/block-editor').resetBlocks(bloques); }
                return true;
            }
            var ed = this.tiny('content');
            if (ed) { ed.setContent(html); ed.save(); return true; }
            var el = $('content');
            if (el) { el.value = html; el.dispatchEvent(new Event('change')); return true; }
            return false;
        },
        ponerExtracto: function (html) {
            if (this.bloques()) {
                wp.data.dispatch('core/editor').editPost({ excerpt: html });
                return true;
            }
            var ed = this.tiny('excerpt');
            if (ed) { ed.setContent(html); ed.save(); return true; }
            var el = $('excerpt');
            if (el) { el.value = html; el.dispatchEvent(new Event('change')); return true; }
            return false;
        }
    };

    // =====================================================================
    // CAJA SEO DEL EDITOR
    // =====================================================================
    function iniciarCaja() {
        var caja = $('hanaqbot-seo-box');
        if (!caja) { return; }

        var fKeyword = $('hanaqbot_seo_keyword');
        var fTitulo = $('hanaqbot_seo_titulo');
        var fDesc = $('hanaqbot_seo_descripcion');
        var fNoindex = $('hanaqbot_seo_noindex');
        var estado = $('hanaqbot-seo-estado');
        var spinner = $('hanaqbot-seo-spinner');
        var btnGenerar = $('hanaqbot-seo-generar');
        var btnReescribir = $('hanaqbot-seo-reescribir');
        var propuesta = $('hanaqbot-seo-propuesta');
        var ultimaPropuesta = null;

        function ocupado(si, texto) {
            if (spinner) { spinner.classList.toggle('is-active', si); }
            [btnGenerar, btnReescribir].forEach(function (b) { if (b) { b.disabled = si; } });
            if (texto !== undefined) { setEstado(texto); }
        }

        function setEstado(texto, error) {
            if (!estado) { return; }
            estado.textContent = texto || '';
            estado.classList.toggle('hanaqbot-seo-estado-error', !!error);
        }

        function tituloEfectivo() {
            var propio = (fTitulo.value || '').trim();
            if (propio) {
                var sufijo = cfg.sufijo || '';
                if (sufijo && propio.toLowerCase().indexOf((cfg.empresa || '').toLowerCase()) === -1) {
                    propio += sufijo;
                }
                return propio;
            }
            return (editor.titulo() + ' ' + (cfg.separador || '–') + ' ' + (cfg.sitio || '')).trim();
        }

        function recortar(texto, max) {
            return texto.length > max ? texto.slice(0, max - 1).replace(/\s+\S*$/, '') + '…' : texto;
        }

        function actualizarContadores() {
            caja.querySelectorAll('.hanaqbot-seo-contador').forEach(function (c) {
                var campo = $(c.getAttribute('data-campo'));
                if (!campo) { return; }
                var min = parseInt(c.getAttribute('data-min'), 10);
                var max = parseInt(c.getAttribute('data-max'), 10);
                var valor = (campo.value || '').trim();
                var n = valor.length;
                if (valor && c.getAttribute('data-sufijo') && campo === fTitulo) {
                    n = tituloEfectivo().length;
                }
                var clase = 'vacio';
                if (n > 0) { clase = (n < min || n > max) ? (n > max + 10 ? 'mal' : 'regular') : 'bien'; }
                c.className = 'hanaqbot-seo-contador hanaqbot-seo-contador-' + clase;
                c.textContent = n + ' / ' + min + '–' + max + ' ' + (t.caracteres || '');
            });
        }

        function actualizarVista() {
            var vt = $('hanaqbot-seo-serp-titulo');
            var vd = $('hanaqbot-seo-serp-desc');
            if (vt) { vt.textContent = recortar(tituloEfectivo(), 62); }
            if (vd) { vd.textContent = recortar((fDesc.value || '').trim() || cfg.descAuto || '', 160); }
            actualizarContadores();
        }

        function datosEditor() {
            return {
                post_id: cfg.postId,
                titulo: editor.titulo(),
                slug: editor.slug(),
                contenido: editor.contenido(),
                extracto: editor.extracto(),
                keyword: fKeyword.value,
                seo_titulo: fTitulo.value,
                seo_desc: fDesc.value,
                noindex: fNoindex && fNoindex.checked ? '1' : '0'
            };
        }

        // --- Análisis ---
        var etiquetasNivel = { bueno: 'Bueno', mejorable: 'Mejorable', debil: 'Débil' };
        var nivelesTxt = (function () {
            var el = caja.querySelector('.hanaqbot-seo-puntaje-txt');
            var cont = caja.querySelector('.hanaqbot-seo-puntaje');
            if (el && cont) {
                ['bueno', 'mejorable', 'debil'].forEach(function (n) {
                    if (cont.classList.contains('hanaqbot-seo-' + n)) { etiquetasNivel[n] = el.textContent; }
                });
            }
            return etiquetasNivel;
        })();

        function pintarAnalisis(r) {
            var cont = $('hanaqbot-seo-analisis');
            if (!cont || !r || !r.checks) { return; }
            cont.innerHTML = '';
            var p = document.createElement('div');
            p.className = 'hanaqbot-seo-puntaje hanaqbot-seo-' + r.nivel;
            var num = document.createElement('span');
            num.className = 'hanaqbot-seo-puntaje-num';
            num.textContent = r.puntaje;
            var txt = document.createElement('span');
            txt.className = 'hanaqbot-seo-puntaje-txt';
            txt.textContent = nivelesTxt[r.nivel] || r.nivel;
            p.appendChild(num);
            p.appendChild(txt);
            cont.appendChild(p);
            var ul = document.createElement('ul');
            ul.className = 'hanaqbot-seo-checks';
            r.checks.forEach(function (c) {
                var li = document.createElement('li');
                li.className = 'hanaqbot-seo-check hanaqbot-seo-check-' + c.estado;
                li.textContent = c.texto;
                ul.appendChild(li);
            });
            cont.appendChild(ul);
        }

        var timerAnalisis = null;
        var analisisEnCurso = 0;
        function analizar() {
            var id = ++analisisEnCurso;
            return ajax('hanaqbot_seo_analizar', datosEditor()).then(function (res) {
                if (id === analisisEnCurso && res.ok) { pintarAnalisis(res.data); }
            }).catch(function () {});
        }
        function analizarLuego() {
            clearTimeout(timerAnalisis);
            timerAnalisis = setTimeout(analizar, 900);
        }

        [fKeyword, fTitulo, fDesc].forEach(function (f) {
            f.addEventListener('input', function () { actualizarVista(); analizarLuego(); });
        });
        if (fNoindex) { fNoindex.addEventListener('change', analizarLuego); }

        var tituloWp = $('title');
        if (tituloWp) { tituloWp.addEventListener('input', actualizarVista); }
        if (editor.bloques() && wp.data.subscribe) {
            var tituloPrevio = editor.titulo();
            wp.data.subscribe(function () {
                var actual = editor.titulo();
                if (actual !== tituloPrevio) { tituloPrevio = actual; actualizarVista(); }
            });
        }

        var btnReanalizar = $('hanaqbot-seo-reanalizar');
        if (btnReanalizar) {
            btnReanalizar.addEventListener('click', function () {
                setEstado(t.analizando || '');
                analizar().then(function () { setEstado(''); });
            });
        }

        // --- Generar título y descripción ---
        if (btnGenerar) {
            btnGenerar.addEventListener('click', function () {
                if (fTitulo.value.trim() && fDesc.value.trim() && !window.confirm(t.confirmarReemp || '¿Continuar?')) {
                    return;
                }
                ocupado(true, t.generando || '');
                ajax('hanaqbot_seo_generar', datosEditor()).then(function (res) {
                    ocupado(false);
                    if (!res.ok) { setEstado((t.error || 'Error:') + ' ' + mensajeError(res), true); return; }
                    if (!fKeyword.value.trim() && res.data.palabra_clave) { fKeyword.value = res.data.palabra_clave; }
                    fTitulo.value = res.data.titulo || '';
                    fDesc.value = res.data.descripcion || '';
                    actualizarVista();
                    analizar();
                    setEstado(t.generado || '');
                }).catch(function () { ocupado(false); setEstado(t.errorRed || 'Error', true); });
            });
        }

        // --- Proponer descripción optimizada ---
        if (btnReescribir) {
            btnReescribir.addEventListener('click', function () {
                ocupado(true, t.reescribiendo || '');
                ajax('hanaqbot_seo_reescribir', datosEditor()).then(function (res) {
                    ocupado(false);
                    if (!res.ok) { setEstado((t.error || 'Error:') + ' ' + mensajeError(res), true); return; }
                    ultimaPropuesta = res.data;
                    // HTML ya filtrado en el servidor con wp_kses (etiquetas de texto únicamente).
                    $('hanaqbot-seo-propuesta-desc').innerHTML = res.data.descripcion_html || '';
                    var corta = $('hanaqbot-seo-propuesta-corta');
                    var cortaWrap = $('hanaqbot-seo-propuesta-corta-wrap');
                    if (corta) { corta.innerHTML = res.data.descripcion_corta_html || ''; }
                    if (cortaWrap) { cortaWrap.hidden = !res.data.descripcion_corta_html; }
                    $('hanaqbot-seo-propuesta-notas').textContent = res.data.notas || '';
                    if (!fKeyword.value.trim() && res.data.palabra_clave) {
                        fKeyword.value = res.data.palabra_clave;
                        actualizarVista();
                    }
                    propuesta.hidden = false;
                    propuesta.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    setEstado(t.reescrito || '');
                }).catch(function () { ocupado(false); setEstado(t.errorRed || 'Error', true); });
            });
        }

        var btnAplicar = $('hanaqbot-seo-aplicar');
        if (btnAplicar) {
            btnAplicar.addEventListener('click', function () {
                if (!ultimaPropuesta) { return; }
                var aviso = (editor.bloques() && !cfg.esProducto) ? t.confirmarBloques : t.confirmarAplicar;
                if (!window.confirm(aviso || '¿Continuar?')) { return; }
                var ok = editor.ponerContenido(ultimaPropuesta.descripcion_html || '');
                if (ok && cfg.esProducto && ultimaPropuesta.descripcion_corta_html) {
                    editor.ponerExtracto(ultimaPropuesta.descripcion_corta_html);
                }
                if (!ok) { setEstado(t.noEditor || '', true); return; }
                propuesta.hidden = true;
                setEstado(t.aplicado || '');
                analizar();
            });
        }

        var btnCopiar = $('hanaqbot-seo-copiar');
        if (btnCopiar) {
            btnCopiar.addEventListener('click', function () {
                if (!ultimaPropuesta) { return; }
                var html = ultimaPropuesta.descripcion_html || '';
                if (ultimaPropuesta.descripcion_corta_html) {
                    html += '\n\n<!-- Descripción corta -->\n' + ultimaPropuesta.descripcion_corta_html;
                }
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(html).then(function () { setEstado(t.copiado || ''); });
                } else {
                    var ta = document.createElement('textarea');
                    ta.value = html;
                    document.body.appendChild(ta);
                    ta.select();
                    document.execCommand('copy');
                    ta.remove();
                    setEstado(t.copiado || '');
                }
            });
        }

        var btnDescartar = $('hanaqbot-seo-descartar');
        if (btnDescartar) {
            btnDescartar.addEventListener('click', function () {
                propuesta.hidden = true;
                ultimaPropuesta = null;
                setEstado('');
            });
        }

        actualizarVista();
    }

    // =====================================================================
    // PESTAÑA SEO: PROCESO EN LOTE
    // =====================================================================
    function iniciarLote() {
        var btnIniciar = $('hanaqbot-seo-lote-iniciar');
        if (!btnIniciar) { return; }
        var btnDetener = $('hanaqbot-seo-lote-detener');
        var progreso = $('hanaqbot-seo-lote-progreso');
        var estado = $('hanaqbot-seo-lote-estado');
        var log = $('hanaqbot-seo-lote-log');
        var detener = false;

        function linea(texto, clase, enlace) {
            var li = document.createElement('li');
            li.className = clase || '';
            if (enlace) {
                var a = document.createElement('a');
                a.href = enlace;
                a.target = '_blank';
                a.rel = 'noopener';
                a.textContent = texto;
                li.appendChild(a);
            } else {
                li.textContent = texto;
            }
            log.appendChild(li);
        }

        function fin(texto) {
            btnIniciar.disabled = false;
            btnDetener.hidden = true;
            estado.textContent = texto;
        }

        btnDetener.addEventListener('click', function () { detener = true; btnDetener.disabled = true; });

        btnIniciar.addEventListener('click', function () {
            detener = false;
            btnIniciar.disabled = true;
            btnDetener.hidden = false;
            btnDetener.disabled = false;
            log.innerHTML = '';
            estado.textContent = t.buscando || '';

            ajax('hanaqbot_seo_pendientes', {}).then(function (res) {
                var ids = res.ok && res.data.ids ? res.data.ids : [];
                if (!res.ok) { fin((t.error || 'Error:') + ' ' + mensajeError(res)); return; }
                if (!ids.length) { fin(t.nadaPendiente || ''); return; }

                progreso.hidden = false;
                progreso.max = ids.length;
                progreso.value = 0;
                var i = 0;
                var fallosSeguidos = 0;

                (function siguiente() {
                    if (detener) { fin(t.detenido || ''); return; }
                    if (i >= ids.length) { fin(t.terminado || ''); return; }
                    estado.textContent = (t.procesando || '') + ' ' + (i + 1) + ' / ' + ids.length + '…';

                    ajax('hanaqbot_seo_lote', { post_id: ids[i] }).then(function (r) {
                        i++;
                        progreso.value = i;
                        var nombre = (r.data && r.data.titulo) ? r.data.titulo : ('#' + ids[i - 1]);
                        if (r.ok) {
                            fallosSeguidos = 0;
                            linea('✓ ' + nombre, 'ok', r.data.editar);
                        } else {
                            fallosSeguidos++;
                            linea('✗ ' + nombre + ' — ' + mensajeError(r), 'error');
                            // Varias caídas seguidas suelen ser cuota agotada: mejor parar.
                            if (fallosSeguidos >= 3 || /quota|rate|429|exhausted/i.test(mensajeError(r))) {
                                fin(t.cuota || '');
                                return;
                            }
                        }
                        setTimeout(siguiente, 700);
                    }).catch(function () {
                        fin(t.errorRed || 'Error');
                    });
                })();
            }).catch(function () { fin(t.errorRed || 'Error'); });
        });
    }

    // =====================================================================
    // SELECTOR DE IMÁGENES (pestaña SEO)
    // =====================================================================
    function iniciarMedia() {
        document.querySelectorAll('[data-hanaqbot-media]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                if (!window.wp || !wp.media) { return; }
                var destino = $(btn.getAttribute('data-hanaqbot-media'));
                var frame = wp.media({
                    title: t.elegirImagen || '',
                    button: { text: t.usarImagen || '' },
                    library: { type: 'image' },
                    multiple: false
                });
                frame.on('select', function () {
                    var att = frame.state().get('selection').first().toJSON();
                    if (destino) { destino.value = att.url; }
                });
                frame.open();
            });
        });
    }

    function iniciar() {
        iniciarCaja();
        iniciarLote();
        iniciarMedia();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
})();
