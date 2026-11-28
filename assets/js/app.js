document.addEventListener('DOMContentLoaded', function() {
    const botName            = hanaqbotData.botName;
    const botPhoto           = hanaqbotData.botPhoto;
    const estadoTexto        = hanaqbotData.estadoTexto || 'En línea';
    const microcopia         = hanaqbotData.microcopia || '';
    const greetingMsg        = hanaqbotData.greeting;
    const greetingContextual = hanaqbotData.greetingContextual || null;
    const quickReplies       = Array.isArray(hanaqbotData.quickReplies) ? hanaqbotData.quickReplies : [];
    const currentProduct     = hanaqbotData.currentProduct || null;
    const autoAbrir          = !!hanaqbotData.autoAbrir;
    const autoAbrirSegundos  = parseInt(hanaqbotData.autoAbrirSegundos, 10) || 30;

    const chatHTML = `
        <div id="hanaqbot-container" aria-live="polite">
            <div id="hanaqbot-header">
                <div class="hanaqbot-header-avatar">
                    <img src="${escapeAttr(botPhoto)}" alt="">
                    <span class="hanaqbot-presence-dot" aria-hidden="true"></span>
                </div>
                <div class="hanaqbot-header-info">
                    <div class="hanaqbot-header-name"></div>
                    <div class="hanaqbot-header-status"></div>
                </div>
                <button id="hanaqbot-close" aria-label="Cerrar chat">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>
            <div id="hanaqbot-messages" role="log"></div>
            <div id="hanaqbot-input-area">
                <div class="hanaqbot-input-wrap">
                    <input type="text" id="hanaqbot-input" placeholder="Escribe tu consulta..." aria-label="Escribe tu mensaje" maxlength="2000">
                    <button id="hanaqbot-send" aria-label="Enviar">
                        <span class="hanaqbot-send-icon" aria-hidden="true">➤</span>
                    </button>
                </div>
                ${microcopia ? `<div class="hanaqbot-microcopia"></div>` : ''}
            </div>
        </div>
        <button id="hanaqbot-trigger" aria-expanded="false" aria-label="Abrir asistente virtual">
            <img src="${escapeAttr(botPhoto)}" alt="${escapeAttr(botName)}" id="hanaqbot-avatar-trigger">
            <span class="hanaqbot-trigger-pulse" aria-hidden="true"></span>
        </button>
    `;
    document.body.insertAdjacentHTML('beforeend', chatHTML);

    const headerName = document.querySelector('.hanaqbot-header-name');
    if (headerName) headerName.textContent = botName;

    const headerStatus = document.querySelector('.hanaqbot-header-status');
    if (headerStatus) headerStatus.textContent = estadoTexto;

    const microcopiaEl = document.querySelector('.hanaqbot-microcopia');
    if (microcopiaEl && microcopia) microcopiaEl.textContent = microcopia;

    const trigger   = document.getElementById('hanaqbot-trigger');
    const container = document.getElementById('hanaqbot-container');
    const closeBtn  = document.getElementById('hanaqbot-close');
    const input     = document.getElementById('hanaqbot-input');
    const sendBtn   = document.getElementById('hanaqbot-send');
    const messages  = document.getElementById('hanaqbot-messages');

    let saludoEnviado = false;
    let chatHistory   = [];
    let isWaiting     = false;

    // ============================================================
    // Pulso diferido del trigger
    // ============================================================
    // El botón flotante aparece de inmediato pero estático. A los 15 segundos,
    // si el usuario no abrió el chat ni lo usó antes en esta sesión, disparamos
    // 3 pulsos discretos como recordatorio. Si abre el chat antes, se cancela.
    let pulseTimer = null;
    const PULSE_DELAY_MS = 15000;
    const PULSE_STORAGE_KEY = 'hanaqbot_chat_used';

    function programarPulso() {
        try {
            if (sessionStorage.getItem(PULSE_STORAGE_KEY) === '1') return;
        } catch (e) {
            // sessionStorage puede estar bloqueado (modo privado). Seguimos sin recuerdo.
        }
        pulseTimer = setTimeout(function() {
            if (container.style.display !== 'flex') {
                trigger.classList.add('is-pulsing');
                setTimeout(function() { trigger.classList.remove('is-pulsing'); }, 6500);
            }
        }, PULSE_DELAY_MS);
    }

    function cancelarPulso() {
        if (pulseTimer) {
            clearTimeout(pulseTimer);
            pulseTimer = null;
        }
        trigger.classList.remove('is-pulsing');
    }

    // ============================================================
    // Apertura automática del chat (configurable desde el admin)
    // ============================================================
    let autoAbrirTimer = null;

    function programarAutoApertura() {
        if (!autoAbrir) return;
        try {
            if (sessionStorage.getItem(PULSE_STORAGE_KEY) === '1') return;
        } catch (e) {}
        autoAbrirTimer = setTimeout(function() {
            if (container.style.display === 'flex') return;
            openChat({});
        }, autoAbrirSegundos * 1000);
    }

    function cancelarAutoApertura() {
        if (autoAbrirTimer) {
            clearTimeout(autoAbrirTimer);
            autoAbrirTimer = null;
        }
    }

    /**
     * Abre el chat. Puede invocarse desde el trigger flotante, desde cualquier
     * elemento con data-hanaqbot-open o .hanaqbot-open, o con window.hanaqbotOpen().
     *
     * @param {object} opts
     * @param {string} opts.message - Mensaje opcional que se envía automáticamente al abrir.
     */
    function openChat(opts) {
        opts = opts || {};

        cancelarPulso();
        cancelarAutoApertura();
        try { sessionStorage.setItem(PULSE_STORAGE_KEY, '1'); } catch (e) {}

        container.style.display = 'flex';
        trigger.style.display = 'none';
        trigger.setAttribute('aria-expanded', 'true');

        if (!saludoEnviado) {
            appendDateSeparator();
            const saludoFinal = greetingContextual || greetingMsg;
            appendBotMessage(saludoFinal, { isHTML: true });
            if (quickReplies.length > 0) renderQuickReplies(quickReplies);
            saludoEnviado = true;
        }

        if (opts.message && typeof opts.message === 'string' && opts.message.trim() !== '') {
            setTimeout(function() { sendMessage(opts.message); }, 400);
        } else {
            input.focus();
        }
    }

    function closeChat() {
        container.style.display = 'none';
        trigger.style.display = 'block';
        trigger.setAttribute('aria-expanded', 'false');
    }

    if (autoAbrir) {
        programarAutoApertura();
    } else {
        programarPulso();
    }

    // Funciones globales para integraciones externas
    window.hanaqbotOpen = openChat;
    window.hanaqbotClose = closeChat;

    trigger.addEventListener('click', function() { openChat(); });

    /**
     * Activa los elementos que deben abrir el chat al hacer clic.
     *
     * 1. ATRIBUTO: <button data-hanaqbot-open>...</button>
     *    <a href="#" data-hanaqbot-open="¿Cuáles son los precios?">Preguntar</a>
     *    Si el atributo tiene valor, ese texto se envía como primer mensaje.
     *
     * 2. CLASE CSS: <button class="hanaqbot-open">...</button>
     *    Útil para botones de BeTheme u otros page-builders. Solo abre el chat.
     */
    function bindOpenTriggers() {
        const selector = '[data-hanaqbot-open], .hanaqbot-open';
        const triggers = document.querySelectorAll(selector);

        triggers.forEach(function(el) {
            if (el.dataset.hanaqbotBound === '1') return;
            el.dataset.hanaqbotBound = '1';

            el.addEventListener('click', function(e) {
                e.preventDefault();
                const msg = el.getAttribute('data-hanaqbot-open');
                openChat({ message: msg && msg.length > 0 ? msg : null });
            });
        });
    }
    bindOpenTriggers();

    // Re-bindear por si la página agrega elementos dinámicamente.
    setTimeout(bindOpenTriggers, 1500);
    setTimeout(bindOpenTriggers, 4000);

    closeBtn.addEventListener('click', closeChat);

    sendBtn.addEventListener('click', () => sendMessage());
    input.addEventListener('keypress', (e) => {
        if (e.key === 'Enter') sendMessage();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && container.style.display === 'flex') {
            closeChat();
        }
    });

    function appendDateSeparator() {
        const wrap = document.createElement('div');
        wrap.className = 'hanaqbot-date-sep';
        const pill = document.createElement('span');
        pill.textContent = 'Hoy';
        wrap.appendChild(pill);
        messages.appendChild(wrap);
    }

    function renderQuickReplies(replies) {
        const wrap = document.createElement('div');
        wrap.className = 'hanaqbot-quick-replies';
        wrap.setAttribute('role', 'group');
        wrap.setAttribute('aria-label', 'Respuestas rápidas');

        replies.forEach(label => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'hanaqbot-quick-btn';
            btn.textContent = label;
            btn.addEventListener('click', () => {
                wrap.remove();
                sendMessage(label);
            });
            wrap.appendChild(btn);
        });

        messages.appendChild(wrap);
        scrollToBottom();
    }

    async function sendMessage(overrideText) {
        const text = (typeof overrideText === 'string' ? overrideText : input.value).trim();
        if (!text || isWaiting) return;

        const safeText = text.slice(0, 2000);

        isWaiting = true;
        sendBtn.disabled = true;
        input.disabled = true;

        chatHistory.push({ role: 'user', parts: [{ text: safeText }] });

        appendUserMessage(safeText);
        if (typeof overrideText !== 'string') input.value = '';
        scrollToBottom();

        const typingEl = appendTypingIndicator();

        try {
            const response = await fetch(hanaqbotData.apiUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': hanaqbotData.nonce
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    mensaje: safeText,
                    historial: chatHistory,
                    contexto_pagina: currentProduct
                })
            });

            isWaiting = false;
            sendBtn.disabled = false;
            input.disabled = false;
            input.focus();
            removeNode(typingEl);

            if (response.status === 429) {
                appendBotMessage('Has alcanzado el límite de mensajes por hora. Intenta más tarde o contáctanos por correo.', { isError: true });
                chatHistory.pop();
                return;
            }
            if (response.status === 403) {
                appendBotMessage('Tu sesión expiró. Por favor recarga la página para continuar.', { isError: true });
                chatHistory.pop();
                return;
            }

            const data = await response.json();
            const msgHTML = data.respuesta || data.message || 'Error inesperado.';
            const msgRaw  = data.respuesta_raw || msgHTML;

            if (data.status === 'success' || data.respuesta) {
                appendBotMessage(msgHTML, { isHTML: true });
                chatHistory.push({ role: 'model', parts: [{ text: msgRaw }] });
            } else {
                appendBotMessage(msgHTML, { isError: true, isHTML: true });
                chatHistory.pop();
            }
        } catch (error) {
            isWaiting = false;
            sendBtn.disabled = false;
            input.disabled = false;
            removeNode(typingEl);
            appendBotMessage('Error de red. Verifica tu conexión.', { isError: true });
            chatHistory.pop();
        }

        scrollToBottom();
    }

    function formatTime() {
        const d = new Date();
        const hh = String(d.getHours()).padStart(2, '0');
        const mm = String(d.getMinutes()).padStart(2, '0');
        return hh + ':' + mm;
    }

    function appendUserMessage(text) {
        const row = document.createElement('div');
        row.className = 'hanaqbot-row hanaqbot-row-user';

        const bubble = document.createElement('div');
        bubble.className = 'hanaqbot-msg-user';
        bubble.textContent = text;
        row.appendChild(bubble);

        messages.appendChild(row);

        const meta = document.createElement('div');
        meta.className = 'hanaqbot-meta hanaqbot-meta-user';
        meta.innerHTML = formatTime() + ' <span class="hanaqbot-checks">✓✓</span>';
        messages.appendChild(meta);
    }

    function appendBotMessage(content, opts = {}) {
        const row = document.createElement('div');
        row.className = 'hanaqbot-row hanaqbot-row-bot';

        const avatar = document.createElement('div');
        avatar.className = 'hanaqbot-msg-avatar';
        const avatarImg = document.createElement('img');
        avatarImg.src = botPhoto;
        avatarImg.alt = '';
        avatar.appendChild(avatarImg);
        row.appendChild(avatar);

        const bubble = document.createElement('div');
        bubble.className = 'hanaqbot-msg-bot' + (opts.isError ? ' error' : '');
        if (opts.isHTML) {
            bubble.innerHTML = content;
            // Activar botones de cards (product-cta y file-cta usan data-url)
            bubble.querySelectorAll('.hanaqbot-product-cta[data-url], .hanaqbot-file-cta[data-url]').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.preventDefault();
                    const url = btn.getAttribute('data-url');
                    if (url) window.open(url, '_blank', 'noopener,noreferrer');
                });
            });
        } else {
            bubble.textContent = content;
        }
        row.appendChild(bubble);

        messages.appendChild(row);

        const meta = document.createElement('div');
        meta.className = 'hanaqbot-meta hanaqbot-meta-bot';
        meta.textContent = formatTime();
        messages.appendChild(meta);
    }

    function appendTypingIndicator() {
        const row = document.createElement('div');
        row.className = 'hanaqbot-row hanaqbot-row-bot hanaqbot-typing-row';

        const avatar = document.createElement('div');
        avatar.className = 'hanaqbot-msg-avatar';
        const avatarImg = document.createElement('img');
        avatarImg.src = botPhoto;
        avatarImg.alt = '';
        avatar.appendChild(avatarImg);
        row.appendChild(avatar);

        const bubble = document.createElement('div');
        bubble.className = 'hanaqbot-msg-bot typing';
        bubble.setAttribute('role', 'status');
        bubble.setAttribute('aria-label', botName + ' está escribiendo');
        bubble.innerHTML = '<span class="dot"></span><span class="dot"></span><span class="dot"></span>';
        row.appendChild(bubble);

        messages.appendChild(row);
        scrollToBottom();
        return row;
    }

    function removeNode(node) {
        if (node && node.parentNode) node.parentNode.removeChild(node);
    }

    function scrollToBottom() {
        messages.scrollTop = messages.scrollHeight;
    }

    function escapeAttr(str) {
        if (typeof str !== 'string') return '';
        return str
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }
});
