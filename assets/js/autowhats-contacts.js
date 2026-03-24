(function($) {
    "use strict";

    if (!$('body').hasClass('autowa-whatsapp_page_autwa-contacts')) {
        return;
    }

    $(document).ready(function() {
        const { __, sprintf } = wp.i18n;
        
        const loader = $('#autwa-loader');
        const messagesContainer = $('#autwa-messages');
        const contactsList = $('#contacts-list');
        const groupsList = $('#groups-list');
        const contactsCount = $('#contacts-count');
        const groupsCount = $('#groups-count');
        const contactsPagination = $('#contacts-pagination');
        const groupsPagination = $('#groups-pagination');
        const searchInput = $('#contact-search');
        const navTabs = $('.nav-tab');

        let allContacts = [];
        let allGroups = [];
        let filteredContacts = [];
        let filteredGroups = [];
        let currentPage = 1;
        const itemsPerPage = 20;

        // --- UTILIDADES ---
        function stringToColor(str) {
            let hash = 0;
            for (let i = 0; i < str.length; i++) {
                hash = str.charCodeAt(i) + ((hash << 5) - hash);
            }
            const c = (hash & 0x00FFFFFF).toString(16).toUpperCase();
            return '#' + '00000'.substring(0, 6 - c.length) + c;
        }

        function getInitials(name) {
            if (!name) return '?';
            const parts = name.trim().split(' ');
            if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
            return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
        }

        function getAvatarBadge(name) {
            const color = stringToColor(name);
            const initials = getInitials(name);
            return `<div class='autwa-avatar-badge' style='width:50px; height:50px; min-width:50px; border-radius:50%; background-color:${color}; color:#fff; display:flex; align-items:center; justify-content:center; font-size:18px; font-weight:600; text-transform:uppercase;'>${initials}</div>`;
        }

        function showLoader() { loader.show(); }
        function hideLoader() { loader.hide(); }

        function showMessage(type, text, isSticky = false) {
            messagesContainer.html(`<div class="notice notice-${type} is-dismissible"><p>${text}</p></div>`);
            if (!isSticky) {
                setTimeout(() => messagesContainer.find('.notice').fadeOut(), 5000);
            }
        }

        // --- CARGA DE DATOS ---
        function loadAllData(force = false) {
            showLoader();
            console.log("AutoWA: Loading data...");

            const pContacts = $.post(autwa_ajax.ajax_url, { action: 'autwa_get_contacts', force_refresh: force, nonce: autwa_ajax.nonce });
            const pGroups = $.post(autwa_ajax.ajax_url, { action: 'autwa_get_groups', force_refresh: force, nonce: autwa_ajax.nonce });

            $.when(pContacts, pGroups).done(function(contactsRes, groupsRes) {
                const cData = contactsRes[0];
                const gData = groupsRes[0];

                // 1. Contactos (FILTRO ESTRICTO)
                if (cData.success) {
                    const rawContacts = cData.data.contacts || [];
                    allContacts = rawContacts.filter(c => {
                        if (!c) return false;
                        let idStr = (typeof c.id === 'object' && c.id) ? c.id._serialized : String(c.id);
                        if (!idStr || !idStr.endsWith('@c.us')) return false; 
                        
                        // Solo Agenda
                        if (c.isMyContact === true || c.isMyContact === 'true') return true;
                        return false; 
                    });
                } else {
                    console.error("AutoWA Error contacts:", cData);
                }

                // 2. Grupos
                if (gData.success) {
                    const rawGroups = gData.data.groups || [];
                    allGroups = rawGroups.filter(g => g && (g.id || g.JID)); 
                } else {
                    console.error("AutoWA Error groups:", gData);
                }

                filteredContacts = allContacts;
                filteredGroups = allGroups;

                updateCounts();
                renderCurrentView(true);
            })
            .fail(function() {
                showMessage('error', 'Server communication error');
            })
            .always(function() {
                hideLoader();
            });
        }

        function updateCounts() {
            contactsCount.text(filteredContacts.length);
            groupsCount.text(filteredGroups.length);
        }

        function renderCurrentView(resetPage = false) {
            if (resetPage) currentPage = 1;

            let activeTabId = $('.nav-tab-active').attr('href') || '#contacts-tab';
            $('.tab-content').hide();
            $(activeTabId).show();

            const term = searchInput.val().toLowerCase().trim();
            
            if (activeTabId === '#contacts-tab') {
                filteredContacts = allContacts.filter(c => {
                    const name = (c.name || c.pushname || c.number || '').toLowerCase();
                    const num = String(c.number || (c.id && c.id.user ? c.id.user : c.id) || '').toLowerCase();
                    return name.includes(term) || num.includes(term);
                });
                filteredContacts.sort((a,b) => (a.name || a.pushname || '').localeCompare(b.name || b.pushname || ''));
                renderPagination(filteredContacts.length, contactsPagination);
                renderItems(filteredContacts, contactsList, 'contact');
            } else {
                filteredGroups = allGroups.filter(g => {
                    const subject = (g.subject || g.name || '').toLowerCase();
                    return subject.includes(term);
                });
                filteredGroups.sort((a,b) => (a.subject || '').localeCompare(b.subject || ''));
                renderPagination(filteredGroups.length, groupsPagination);
                renderItems(filteredGroups, groupsList, 'group');
            }
        }

        function renderItems(items, container, type) {
            container.empty();

            if (items.length === 0) {
                container.html(`<p style="padding:20px; text-align:center; color:#666; width:100%;">No ${type}s found.</p>`);
                return;
            }

            const start = (currentPage - 1) * itemsPerPage;
            const end = start + itemsPerPage;
            const pageItems = items.slice(start, end);

            pageItems.forEach(item => {
                let idStr = '', name = '', subInfo = '', avatarUrl = '', extraBadges = '';
                
                if (type === 'contact') {
                    idStr = (typeof item.id === 'object' && item.id) ? item.id._serialized : item.id;
                    name = item.name || item.pushname || item.number || 'Unknown';
                    const number = item.number || (idStr ? idStr.replace('@c.us', '') : '');
                    subInfo = number ? `+${number}` : '';
                    if (item.isMyContact) extraBadges += '<span title="Saved" style="margin-left:5px;">📒</span>';
                    
                    avatarUrl = autwa_ajax.ajax_url + '?action=autwa_get_picture&chat_id=' + encodeURIComponent(idStr) + '&nonce=' + autwa_ajax.nonce;
                
                } else { // Group
                    idStr = item.JID || item.id;
                    if(typeof idStr === 'object') idStr = idStr._serialized;
                    name = item.subject || item.name || 'Unknown Group';
                    
                    // --- CORRECCIÓN: Si es 0 o indefinido, no mostrar nada ---
                    let count = item.participantCount;
                    if (count === undefined || count === null) {
                        count = (item.participants && Array.isArray(item.participants)) ? item.participants.length : 0;
                    }
                    
                    if (count > 0) {
                        subInfo = `${count} participants`;
                    } else {
                        subInfo = ''; // Dejar vacío si es 0
                    }
                    
                    avatarUrl = autwa_ajax.ajax_url + '?action=autwa_get_picture&chat_id=' + encodeURIComponent(idStr) + '&nonce=' + autwa_ajax.nonce;
                }

                // Generar fallback de avatar (círculo con iniciales) y escapar comillas
                const fallbackHTML = getAvatarBadge(name).replace(/'/g, "&apos;");

                const html = `
                    <div class="autwa-contact-card" data-id="${idStr}" style="cursor:pointer; display:flex; align-items:center; border-bottom:1px solid #eee; padding: 10px;">
                        
                        <div class="autwa-card-avatar" style="flex: 0 0 50px; margin-right:15px;">
                             <img src="${avatarUrl}" alt="${name}" loading="lazy"
                                  style="width: 50px !important; height: 50px !important; border-radius: 50%; object-fit: cover; display:block; background:#eee;"
                                  data-fallback='${fallbackHTML}'
                                  onerror="this.outerHTML=this.dataset.fallback">
                        </div>

                        <div class="autwa-card-info" style="flex-grow:1; overflow:hidden;">
                            <h4 style="margin:0 0 4px 0; font-size:14px; font-weight:600; color:#2d3748;">${name} ${extraBadges}</h4>
                            <p style="margin:0; font-size:12px; color:#718096;">${subInfo}</p>
                        </div>
                        
                        <div class="autwa-card-actions" style="margin-left:10px;">
                            <button class="button action-chat" title="Open Chat" style="border-radius:50%; width:32px; height:32px; padding:0; display:flex; align-items:center; justify-content:center;">
                                <span class="dashicons dashicons-format-chat"></span>
                            </button>
                        </div>
                    </div>
                `;
                container.append(html);
            });

            $('.action-chat, .autwa-contact-card').off('click').on('click', function(e) {
                if ($(e.target).closest('.action-chat').length > 0 && !$(this).hasClass('action-chat')) return;
                e.preventDefault();
                const card = $(this).closest('.autwa-contact-card');
                const chatId = card.attr('data-id');
                if(chatId) {
                    window.location.href = 'admin.php?page=autwa-chats&chat_id=' + encodeURIComponent(chatId);
                }
            });
        }

        function renderPagination(totalItems, container) {
            container.empty();
            const totalPages = Math.ceil(totalItems / itemsPerPage);
            if (totalPages <= 1) return;

            let html = '';
            if (currentPage > 1) html += `<a class="button page-numbers" href="#" data-page="${currentPage - 1}">«</a>`;
            for (let i = 1; i <= totalPages; i++) {
                if (i === 1 || i === totalPages || (i >= currentPage - 2 && i <= currentPage + 2)) {
                     const activeClass = (i === currentPage) ? 'button-primary' : 'button-secondary';
                     html += `<a class="button ${activeClass} page-numbers" href="#" data-page="${i}" style="margin:0 2px;">${i}</a>`;
                } else if (i === currentPage - 3 || i === currentPage + 3) {
                     html += `<span class="page-numbers dots">...</span>`;
                }
            }
            if (currentPage < totalPages) html += `<a class="button page-numbers" href="#" data-page="${currentPage + 1}">»</a>`;
            container.html(html);
        }

        navTabs.on('click', function(e) {
            e.preventDefault();
            navTabs.removeClass('nav-tab-active');
            $(this).addClass('nav-tab-active');
            currentPage = 1;
            renderCurrentView(true);
        });

        $('.autwa-pagination-container').on('click', '.page-numbers[data-page]', function(e) {
            e.preventDefault();
            currentPage = parseInt($(this).data('page'));
            renderCurrentView(false);
            $('html, body').animate({ scrollTop: $('.autwa-full-header').offset().top - 50 }, 300);
        });

        $('#refresh-contacts-btn').on('click', () => loadAllData(true));

        searchInput.on('keyup', debounce(function() {
            currentPage = 1; 
            renderCurrentView(true);
        }, 400));

        function debounce(func, wait) {
            let timeout;
            return function(...args) {
                clearTimeout(timeout);
                timeout = setTimeout(() => func.apply(this, args), wait);
            };
        }

        loadAllData(false);
    });
})(jQuery);