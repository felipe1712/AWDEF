jQuery(document).ready(function($) {
    'use strict';

    class AutoWAChats {
        constructor() {
            this.currentChatId = null;
            this.currentSession = 'default';
            this.currentAttachment = null;
            this.messagesPollInterval = null;
            
            this.sendMessage = this.sendMessage.bind(this);
            this.checkNewMessages = this.checkNewMessages.bind(this);

            this.cacheDOM();
            this.createImageModal(); // Crear el HTML del modal al inicio
            this.bindEvents();
            this.init();
        }

        cacheDOM() {
            this.elements = {
                chatsList: $('#chats-list'),
                messagesList: $('#messages-list'),
                messageInput: $('#message-input'),
                sendBtn: $('#send-message-btn'),
                chatView: $('#chat-view'),
                chatWelcome: $('#chat-welcome'),
                refreshBtn: $('#refresh-chats-btn'),
                searchInput: $('#chat-search-input'),
                loader: $('#autwa-loader')
            };
        }

        // Generador del Modal (Lightbox) ---
        createImageModal() {
            if ($('#autwa-image-modal').length === 0) {
                $('body').append(`
                    <div id="autwa-image-modal" style="display:none; position:fixed; z-index:999999; left:0; top:0; width:100%; height:100%; overflow:hidden; background-color:rgba(0,0,0,0.9); align-items:center; justify-content:center;">
                        <span id="autwa-modal-close" style="position:absolute; top:20px; right:30px; color:#f1f1f1; font-size:40px; font-weight:bold; cursor:pointer; z-index:1000000;">&times;</span>
                        <img class="autwa-modal-content" id="autwa-modal-img" style="margin: auto; display: block; max-width: 90%; max-height: 90vh; object-fit: contain; border-radius: 4px; box-shadow: 0 0 20px rgba(0,0,0,0.5);">
                        <div id="autwa-modal-caption" style="margin: auto; display: block; width: 80%; text-align: center; color: #ccc; padding: 10px 0; height: 150px;"></div>
                    </div>
                `);
                
                // Eventos del modal
                $('#autwa-modal-close').on('click', () => $('#autwa-image-modal').fadeOut());
                $('#autwa-image-modal').on('click', (e) => {
                    if (e.target.id === 'autwa-image-modal') $('#autwa-image-modal').fadeOut();
                });
            }
        }

        bindEvents() {
            this.elements.chatsList.on('click', '.autwa-list-item', (e) => {
                const $el = $(e.currentTarget);
                const chatId = $el.attr('data-id');
                
                let session = $el.attr('data-session') || $el.data('session');
                if (!session || session === 'default' || session === 'undefined') {
                    session = this.currentSession;
                }
                this.selectChat(chatId, session);
            });

            this.elements.refreshBtn.on('click', () => {
                this.fetchChats(true);
            });

            this.elements.sendBtn.on('click', () => this.sendMessage());

            this.elements.messageInput.on('keypress', (e) => {
                if (e.which === 13 && !e.shiftKey) {
                    e.preventDefault();
                    this.sendMessage();
                }
            });

            // --- NUEVO: Evento para abrir el modal al hacer clic en una imagen ---
            this.elements.messagesList.on('click', '.autwa-message-image', (e) => {
                e.preventDefault();
                const src = $(e.currentTarget).attr('src');
                const highResSrc = src.replace('&visualize=true', '&visualize=false'); // Intentar cargar full res si aplica
                
                // Usamos la visualización actual por rapidez
                $('#autwa-modal-img').attr('src', src);
                $('#autwa-image-modal').css('display', 'flex').hide().fadeIn();
            });

            // Adjuntos
            if ($('#autwa-chat-file-input').length === 0) {
                $('<input type="file" id="autwa-chat-file-input" style="display:none" accept="image/*,application/pdf,.doc,.docx,.xls,.xlsx,.txt">').appendTo('body');
            }
            
            const $attachBtn = $('<button id="attach-file-btn" type="button" class="button" title="Adjuntar archivo" style="margin-right:5px;"><span class="dashicons dashicons-paperclip"></span></button>');
            if ($('#attach-file-btn').length === 0) {
                this.elements.sendBtn.before($attachBtn);
            }

            $(document).on('click', '#attach-file-btn', (e) => {
                e.preventDefault();
                $('#autwa-chat-file-input').click();
            });

            $(document).on('change', '#autwa-chat-file-input', (e) => {
                if (e.target.files.length > 0) {
                    this.handleFileUpload(e.target.files[0]);
                }
            });

            $(document).on('click', '#remove-attachment-btn', () => {
                this.clearAttachment();
            });
        }

        init() {
            $.post(autwa_ajax.ajax_url, { 
                action: 'autwa_get_current_config', 
                nonce: autwa_ajax.nonce 
            }, (response) => {
                if (response.success && response.data.config.session_name) {
                    this.currentSession = response.data.config.session_name;
                }
                this.fetchChats();
            }).fail(() => {
                this.fetchChats();
            });
            
            setInterval(() => this.fetchChats(false), 30000);
        }

        fetchChats(force = false) {
            const $btn = this.elements.refreshBtn;
            if(force) $btn.addClass('spin'); 
            
            if (!force && this.elements.chatsList.children().length === 0) {
                this.elements.chatsList.html('<div class="autwa-spinner"></div>');
            }

            $.post(autwa_ajax.ajax_url, {
                action: 'autwa_get_chats',
                force_refresh: force,
                nonce: autwa_ajax.nonce
            }, (response) => {
                $btn.removeClass('spin');
                if (response.success) {
                    this.renderChatList(response.data.chats);
                    this.syncChatListWithBuffer();
                } else {
                    console.error('Error fetching chats:', response);
                    if (this.elements.chatsList.children().length === 0) {
                        this.elements.chatsList.html('<p style="padding:10px; color:#d63638;">Error loading chats.</p>');
                    }
                }
            }).fail(() => {
                $btn.removeClass('spin');
                if (this.elements.chatsList.children().length === 0) {
                    this.elements.chatsList.html('<p style="padding:10px; color:#d63638;">Connection error.</p>');
                }
            });
        }

        renderChatList(chats) {
            this.elements.chatsList.empty();

            if (!chats || chats.length === 0) {
                this.elements.chatsList.html('<p class="no-chats" style="padding:15px; text-align:center; color:#666;">No active chats found.</p>');
                return;
            }

            const fallbackAvatar = 'https://upload.wikimedia.org/wikipedia/commons/7/7c/Profile_avatar_placeholder_large.png?20150327203541';

            chats.forEach(chat => {
                let lastMsg = '';
                let timestamp = '';
                
                if (chat.lastMessage) {
                    if (typeof chat.lastMessage === 'object') {
                        lastMsg = chat.lastMessage.body || (chat.lastMessage.type === 'image' ? '📷 Image' : '');
                        if(chat.lastMessage.timestamp) {
                            timestamp = this.formatTime(chat.lastMessage.timestamp);
                        }
                    } else {
                        lastMsg = chat.lastMessage; 
                    }
                }
                
                if (!timestamp && chat.last_message_timestamp) {
                     timestamp = this.formatTime(chat.last_message_timestamp);
                }

                const name = chat.name || chat.id.replace('@c.us', '');
                const unreadClass = (chat.unreadCount > 0) ? 'unread' : '';
                const avatar = chat.profile_pic_url || chat.picture || fallbackAvatar;

                // --- ESTRATEGIA "CONTENEDOR RÍGIDO" PARA AVATARES ---
                // Usamos 'flex: 0 0 45px' para impedir que el contenedor se encoja o estire.
                const html = `
                    <div class="autwa-list-item ${unreadClass}" data-id="${chat.id}" data-session="${this.currentSession}" style="display:flex; align-items:center; padding:10px; cursor:pointer; border-bottom:1px solid #f0f0f0;">
                        
                        <div class="autwa-avatar-wrapper" style="
                            flex: 0 0 45px !important; 
                            width: 45px !important; 
                            height: 45px !important; 
                            margin-right: 12px !important; 
                            border-radius: 50% !important; 
                            overflow: hidden !important; 
                            position: relative !important;
                            background: #eee;
                        ">
                            <img src="${avatar}" alt="${name}" 
                                 style="
                                    width: 100% !important; 
                                    height: 100% !important; 
                                    object-fit: cover !important; 
                                    display: block !important; 
                                    margin: 0 !important; 
                                    padding: 0 !important;
                                    min-height: 100% !important;
                                    min-width: 100% !important;
                                 "
                                 onerror="this.onerror=null; this.src='${fallbackAvatar}'">
                        </div>

                        <div class="autwa-chat-info" style="flex-grow:1; min-width:0; overflow: hidden;">
                            <div class="autwa-chat-header" style="display:flex; justify-content:space-between; margin-bottom:4px; align-items: center;">
                                <span class="autwa-chat-name" style="font-weight:600; font-size:14px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width: 65%; display:block;">${name}</span>
                                <span class="autwa-chat-time" style="font-size:11px; color:#999; flex-shrink:0;">${timestamp}</span>
                            </div>
                            <div class="autwa-chat-preview" style="display:flex; justify-content:space-between; align-items: center;">
                                <span class="autwa-last-message" style="font-size:13px; color:#666; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:80%; display:block;">${lastMsg}</span>
                                ${chat.unreadCount > 0 ? `<span class="autwa-badge" style="background:#25D366; color:#fff; border-radius:10px; padding:2px 6px; font-size:10px; font-weight:bold; min-width: 15px; text-align: center;">${chat.unreadCount}</span>` : ''}
                            </div>
                        </div>
                    </div>
                `;
                this.elements.chatsList.append(html);
            });
        }

        syncChatListWithBuffer() {
            if (!this.currentSession || this.currentSession === 'default') return;

            $.post(autwa_ajax.ajax_url, {
                action: 'autwa_get_recent_buffer',
                session: this.currentSession,
                nonce: autwa_ajax.nonce
            }, (response) => {
                if (response.success && response.data.messages && response.data.messages.length > 0) {
                    const msgs = response.data.messages.sort((a,b) => (a.timestamp || 0) - (b.timestamp || 0));
                    msgs.forEach(msg => {
                        let chatId = msg.fromMe ? msg.to : msg.from;
                        this.updateChatListPreview(chatId, msg);
                    });
                }
            });
        }

        updateChatListPreview(chatId, msg) {
            let $chatItem = this.elements.chatsList.find(`.autwa-list-item[data-id="${chatId}"]`);
            
            if ($chatItem.length === 0 && chatId) {
                const cleanId = chatId.replace('@c.us', '');
                $chatItem = this.elements.chatsList.find(`.autwa-list-item[data-id^="${cleanId}"]`);
            }

            if ($chatItem.length > 0) {
                const bodyText = msg.body || (msg.type === 'image' ? '📷 Image' : (msg.type === 'ptt' ? '🎤 Audio' : 'New message'));
                const timeStr = this.formatTime(msg.timestamp);

                $chatItem.find('.autwa-last-message').text(bodyText);
                $chatItem.find('.autwa-chat-time').text(timeStr);
                
                $chatItem.parent().prepend($chatItem);
                
                if (!msg.fromMe && this.currentChatId !== chatId) {
                    $chatItem.addClass('unread');
                }
            } 
        }

        selectChat(chatId, sessionName) {
            this.currentChatId = chatId;
            if (sessionName && sessionName !== 'default') {
                this.currentSession = sessionName;
            }

            this.elements.chatsList.find('.autwa-list-item').css('background', 'transparent');
            this.elements.chatsList.find(`.autwa-list-item[data-id="${chatId}"]`).css('background', '#f0f2f5'); 

            this.elements.chatWelcome.hide();
            this.elements.chatView.show();
            this.elements.messagesList.html('<div class="autwa-spinner"></div>');
            
            const pHistory = $.post(autwa_ajax.ajax_url, {
                action: 'autwa_get_chat_messages',
                chat_id: chatId,
                session: this.currentSession,
                nonce: autwa_ajax.nonce
            });

            const pBuffer = $.post(autwa_ajax.ajax_url, {
                action: 'autwa_get_recent_buffer',
                chat_id: chatId, 
                session: this.currentSession,
                nonce: autwa_ajax.nonce
            });

            $.when(pHistory, pBuffer).done((rHistory, rBuffer) => {
                const historyData = (rHistory[0] && rHistory[0].success) ? rHistory[0].data.messages : [];
                const bufferData = (rBuffer[0] && rBuffer[0].success) ? rBuffer[0].data.messages : [];

                const messagesMap = new Map();
                historyData.forEach(msg => { if(msg.id) messagesMap.set(String(msg.id), msg); });
                bufferData.forEach(msg => { if(msg.id) messagesMap.set(String(msg.id), msg); });

                const finalMessages = Array.from(messagesMap.values());
                finalMessages.sort((a, b) => (a.timestamp || 0) - (b.timestamp || 0));

                this.elements.messagesList.empty(); 
                this.renderMessages(finalMessages);
                this.scrollToBottom();

            }).fail((err) => {
                console.error("Error loading chat hybrid:", err);
                this.elements.messagesList.html('<p style="text-align:center; color:#d00;">Error loading messages.</p>');
            });

            this.startFastPolling(chatId);
        }

        renderMessages(msg) {
            const isMe = msg.fromMe;
            const messageClass = isMe ? 'from-me' : 'from-them';
            const time = this.formatTime(msg.timestamp);
            
            // Detección de tipo
            const isImage = msg.type === 'image' || (msg.media && msg.media.mimetype && msg.media.mimetype.startsWith('image'));
            const isDoc = msg.type === 'document' || (msg.hasMedia && !isImage);

            let contentHtml = '';

            if (isImage) {
                // --- CAMBIO: Lógica de URL de imagen ---
                // 1. Si tiene data local (recién enviado), úsala.
                // 2. Si tiene URL directa (respuesta de API), úsala.
                // 3. Si no, construye la URL del proxy de WordPress.
                let imgUrl = '';
                if (msg._localData) {
                    imgUrl = msg._localData; // Base64 directo
                } else if (msg.media && msg.media.url) {
                    imgUrl = msg.media.url;
                } else {
                    // Fallback al proxy de WP para cargar la imagen
                    imgUrl = `${autwa_ajax.ajax_url}?action=autwa_get_media_file&message_id=${msg.id}&chat_id=${this.currentChatId}&nonce=${autwa_ajax.nonce}&visualize=true`;
                }
                
                contentHtml = `
                    <div class="autwa-msg-image-wrapper">
                        <img src="${imgUrl}" class="autwa-msg-image" onclick="window.open('${imgUrl}', '_blank')" style="cursor:pointer; max-width:250px; border-radius:4px;">
                    </div>
                    ${msg.body ? `<div class="autwa-msg-caption">${this.linkify(msg.body)}</div>` : ''}
                `;
                // --------------------------------------
            } else if (isDoc) {
                const filename = (msg.media && msg.media.filename) ? msg.media.filename : 'Documento';
                contentHtml = `
                    <div class="autwa-msg-doc">
                        <span class="dashicons dashicons-media-document"></span> 
                        <span style="font-style:italic;">${filename}</span>
                        ${msg._localData ? ' <small>(Subiendo...)</small>' : ''}
                    </div>
                     ${msg.body && msg.body !== filename ? `<div class="autwa-msg-caption">${this.linkify(msg.body)}</div>` : ''}
                `;
            } else {
                // Texto normal
                contentHtml = this.linkify(msg.body);
            }

            return `
                <div id="msg-${msg.id}" class="autwa-message ${messageClass}">
                    <div class="autwa-message-content">${contentHtml}</div>
                    <div class="autwa-message-meta">
                        ${time} 
                        ${isMe ? '<span class="dashicons dashicons-yes" style="font-size:12px; height:12px; width:12px;"></span>' : ''}
                    </div>
                </div>
            `;
        }

        startFastPolling(chatId) {
            if (this.messagesPollInterval) clearInterval(this.messagesPollInterval);
            this.messagesPollInterval = setInterval(() => {
                if (String(this.currentChatId) === String(chatId) && this.elements.chatView.is(':visible')) {
                    this.checkNewMessages(chatId);
                } else {
                    clearInterval(this.messagesPollInterval);
                }
            }, 3000);
        }

        checkNewMessages(chatId) {
            $.post(autwa_ajax.ajax_url, {
                action: 'autwa_get_recent_buffer',
                chat_id: chatId,
                session: this.currentSession
            }, (response) => {
                if (response.success && response.data.messages && response.data.messages.length > 0) {
                    const newMsgs = response.data.messages;
                    if (String(this.currentChatId) === String(chatId)) {
                        this.renderMessages(newMsgs);
                    }
                    newMsgs.sort((a, b) => b.timestamp - a.timestamp);
                    this.updateChatListPreview(chatId, newMsgs[0]);
                }
            });
        }

       sendMessage() {
            const text = this.elements.messageInput.val().trim();
            
            // Validar que haya algo que enviar
            if (!text && !this.currentAttachment) return;

            const chatId = this.currentChatId;
            
            // Construcción de Mensaje Temporal Rico ---
            const tempMsg = {
                id: 'temp_' + Date.now(),
                fromMe: true,
                body: text, // Usar el texto real del input como caption
                timestamp: Math.floor(Date.now() / 1000),
                type: 'chat',
                hasMedia: false,
                ack: 0 // Reloj/Pendiente
            };

            // Si hay adjunto, configuramos la data para que renderMessage lo muestre
            if (this.currentAttachment) {
                tempMsg.hasMedia = true;
                tempMsg.media = {
                    // Usamos el Base64 directo para previsualización inmediata
                    mimetype: this.currentFileDetails ? this.currentFileDetails.type : 'application/octet-stream',
                    filename: this.currentFileDetails ? this.currentFileDetails.name : 'file',
                    url: null // null indica que no hay URL de servidor todavía, pero tenemos data local
                };

                // Truco para pasar el Base64 al renderizador si este soporta data directa
                // Ojo: renderMessage debe priorizar esto si existe.
                tempMsg._localData = this.currentAttachment; 

                if (tempMsg.media.mimetype.startsWith('image')) {
                    tempMsg.type = 'image';
                } else {
                    tempMsg.type = 'document';
                    // Si es documento y no hay texto, mostramos el nombre del archivo
                    if (!tempMsg.body) tempMsg.body = tempMsg.media.filename;
                }
            }
            // ----------------------------------------------------

            // 1. Renderizar inmediatamente (UI Optimista)
            this.appendMessage(tempMsg);
            this.scrollToBottom();

            // Guardar referencias para el envío AJAX
            const payload = {
                action: 'autwa_send_message',
                nonce: autwa_ajax.nonce,
                chat_id: chatId,
                message: text
            };

            if (this.currentAttachment) {
                payload.attachment = this.currentAttachment;
                payload.attachment_type = this.currentFileDetails.type;
                payload.attachment_filename = this.currentFileDetails.name;
            }

            // Limpiar UI
            this.elements.messageInput.val('');
            this.clearAttachment();

            // 2. Enviar al Servidor
            $.post(autwa_ajax.ajax_url, payload)
                .done((response) => {
                    if (response.success) {
                        // Opcional: Actualizar el check de 'temp_' a 'sent' visualmente si quisieras
                        // Pero el polling se encargará de traer el mensaje real en unos segundos.
                        console.log('Mensaje enviado:', response);
                    } else {
                        console.error('Error enviando:', response);
                        // Feedback visual de error simple
                        $(`#msg-${tempMsg.id}`).css('opacity', '0.5').attr('title', 'Error al enviar');
                    }
                })
                .fail((err) => {
                    console.error('Error de red:', err);
                    $(`#msg-${tempMsg.id}`).css('border-right', '3px solid red');
                });
        }

        handleFileUpload(e) {
            const file = e.target.files[0];
            if (!file) return;

            this.currentFileDetails = {
                name: file.name,
                type: file.type
            };
            // ----------------------------------------------------

            const reader = new FileReader();
            reader.onload = (e) => {
                this.currentAttachment = e.target.result;
                this.showAttachmentPreview(file.name, file.type);
            };
            reader.readAsDataURL(file);
        }

        showAttachmentPreview(filename, type) {
            let $previewArea = $('#attachment-preview-area');
            if ($previewArea.length === 0) {
                $previewArea = $(`
                    <div id="attachment-preview-area" style="padding:10px; background:#f0f0f0; border-bottom:1px solid #ddd; display:flex; justify-content:space-between; align-items:center;">
                        <span id="preview-filename" style="font-weight:500;"></span>
                        <button id="remove-attachment-btn" type="button" style="background:none; border:none; cursor:pointer; font-weight:bold; color:#d00;">&times;</button>
                    </div>
                `);
                this.elements.messageInput.parent().parent().before($previewArea);
            }
            $('#preview-filename').text(`📎 ${filename}`);
            $previewArea.show();
        }

        clearAttachment() {
            this.currentAttachment = null;
            $('#attachment-preview-area').hide();
            $('#autwa-chat-file-input').val(''); 
        }

        scrollToBottom() {
            const el = this.elements.messagesList[0];
            if(el) el.scrollTop = el.scrollHeight;
        }

        formatTime(timestamp) {
            if (!timestamp) return '';
            const date = new Date(timestamp < 100000000000 ? timestamp * 1000 : timestamp);
            const now = new Date();
            if (date.toDateString() === now.toDateString()) {
                return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
            }
            return date.toLocaleDateString();
        }

        linkify(text) {
            if (!text) return '';
            const urlRegex = /(https?:\/\/[^\s]+)/g;
            return text.replace(urlRegex, function(url) {
                return '<a href="' + url + '" target="_blank">' + url + '</a>';
            }).replace(/\n/g, '<br>');
        }
    }

    new AutoWAChats();
});