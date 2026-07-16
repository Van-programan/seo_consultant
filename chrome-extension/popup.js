const productUrlEl = document.getElementById('productUrl');
const searchQueryEl = document.getElementById('searchQuery');
const parseBtn = document.getElementById('parseBtn');
const clearBtn = document.getElementById('clearBtn');
const monitorBtn = document.getElementById('monitorBtn');
const historyToggleBtn = document.getElementById('historyToggleBtn');
const historyDropdown = document.getElementById('historyDropdown');
const historyContent = document.getElementById('historyContent');
const statusEl = document.getElementById('status');
const resultsWrapper = document.getElementById('resultsWrapper');
const resultsLeft = document.getElementById('resultsLeft');
const recText = document.getElementById('recText');

let lastResult = null;
let isHistoryOpen = false;
let isMonitoringOn = false;
let backgroundPort = null;

document.addEventListener('DOMContentLoaded', async () => {
    try {
        backgroundPort = chrome.runtime.connect({ name: 'popup' });
        backgroundPort.onMessage.addListener((msg) => {
            if (msg.type === 'sse-event') {
                const { event, data } = msg;
                
                if (event === 'status') {
                    showStatus(data, 'loading');
                } else if (event === 'result') {
                    const marketplace = lastResult?.marketplace || detectMarketplace(productUrlEl.value);
                    const searchQuery = lastResult?.searchQuery || searchQueryEl.value;
                    const article = lastResult?.article || extractArticleFromUrl(productUrlEl.value, marketplace);
                    
                    lastResult = {
                        data: data,
                        marketplace: marketplace,
                        searchQuery: searchQuery,
                        article: article,
                        url: productUrlEl.value
                    };

                    renderProducts(data, marketplace, searchQuery, article);
                    renderRecommendations(data.recommendations || 'Рекомендации не сгенерированы');

                    monitorBtn.disabled = false;
                    monitorBtn.textContent = 'В мониторинг';
                    if (article) {
                        checkIfMonitored(article);
                    }

                    showStatus(`Готово! Найдено ${data.competitors?.length || 0} конкурентов`, 'success');
                    resultsWrapper.className = 'results-wrapper visible';
                    parseBtn.disabled = false;
                    parseBtn.textContent = 'Анализировать';
                    
                } else if (event === 'error') {
                    showStatus(data, 'error');
                    parseBtn.disabled = false;
                    parseBtn.textContent = 'Анализировать';
                    monitorBtn.disabled = true;
                    monitorBtn.textContent = 'В мониторинг';
                    resultsWrapper.className = 'results-wrapper';
                    resultsLeft.innerHTML = '';
                    recText.innerHTML = '<div class="rec-loading">Здесь появятся рекомендации после анализа...</div>';
                }
            } else if (msg.type === 'sse-close') {
                if (parseBtn.disabled) {
                    parseBtn.disabled = false;
                    parseBtn.textContent = 'Анализировать';
                }
            }
        });
        
        backgroundPort.onDisconnect.addListener(() => {
            backgroundPort = null;
            parseBtn.disabled = false;
            parseBtn.textContent = 'Анализировать';
        });
        
    } catch (error) {
        showStatus('Ошибка подключения к расширению. Перезагрузите расширение.', 'error');
        backgroundPort = null;
    }

    try {
        const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });
        const url = tab.url || '';
        if (url.includes('wildberries.ru') || url.includes('ozon.ru')) {
            productUrlEl.value = url;
        }
    } catch (e) {
        console.log('Не удалось получить URL вкладки');
    }

    loadHistory();
});

parseBtn.addEventListener('click', handleParse);
clearBtn.addEventListener('click', handleClear);
monitorBtn.addEventListener('click', handleStartMonitoring);
historyToggleBtn.addEventListener('click', toggleHistory);

productUrlEl.addEventListener('keydown', (e) => { if (e.key === 'Enter') handleParse(); });
searchQueryEl.addEventListener('keydown', (e) => { if (e.key === 'Enter') handleParse(); });

async function handleParse() {
    if (!backgroundPort) {
        try {
            backgroundPort = chrome.runtime.connect({ name: 'popup' });
        } catch (e) {
            showStatus('Ошибка подключения к расширению', 'error');
            return;
        }
    }
    
    const url = productUrlEl.value.trim();
    const searchQuery = searchQueryEl.value.trim();

    if (!url) {
        showStatus('Введите ссылку на карточку товара', 'error');
        return;
    }
    if (!searchQuery) {
        showStatus('Введите поисковый запрос', 'error');
        return;
    }

    const marketplace = detectMarketplace(url);
    if (marketplace === 'unknown') {
        showStatus('Поддерживаются только Wildberries и Ozon', 'error');
        return;
    }

    const article = extractArticleFromUrl(url, marketplace);
    if (!article) {
        showStatus('Не удалось извлечь артикул из URL', 'error');
        return;
    }

    showStatus('Отправка запроса...', 'loading');

    const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });
    const tabId = tab.id;

    parseBtn.disabled = true;
    parseBtn.textContent = 'Загрузка...';
    monitorBtn.disabled = true;
    monitorBtn.textContent = 'В мониторинг';
    resultsWrapper.className = 'results-wrapper';
    resultsLeft.innerHTML = '';
    recText.innerHTML = '<div class="rec-loading">Анализ данных и генерация рекомендаций...</div>';

    lastResult = {
        marketplace: marketplace,
        searchQuery: searchQuery,
        article: article,
        url: url
    };

    const timeoutId = setTimeout(() => {
        if (parseBtn.disabled) {
            parseBtn.disabled = false;
            parseBtn.textContent = 'Анализировать';
            showStatus('Превышено время ожидания ответа от сервера (5 минут)', 'error');
        }
    }, 300000);

    try {
        chrome.runtime.sendMessage({
            action: 'parseProduct',
            data: { url, searchQuery, tabId }
        }, (response) => {
            clearTimeout(timeoutId);
            
            if (chrome.runtime.lastError) {
                showStatus(chrome.runtime.lastError.message, 'error');
                parseBtn.disabled = false;
                parseBtn.textContent = 'Анализировать';
                return;
            }
            
            if (response && !response.success) {
                showStatus(response.error || 'Неизвестная ошибка', 'error');
                parseBtn.disabled = false;
                parseBtn.textContent = 'Анализировать';
                monitorBtn.disabled = true;
                monitorBtn.textContent = 'В мониторинг';
                resultsWrapper.className = 'results-wrapper';
                resultsLeft.innerHTML = '';
                recText.innerHTML = '<div class="rec-loading">Здесь появятся рекомендации после анализа...</div>';
                return;
            }
        });
    } catch (error) {
        clearTimeout(timeoutId);
        showStatus(error.message || 'Неизвестная ошибка', 'error');
        parseBtn.disabled = false;
        parseBtn.textContent = 'Анализировать';
    }
}

function handleClear() {
    productUrlEl.value = '';
    searchQueryEl.value = '';
    resultsWrapper.className = 'results-wrapper';
    resultsLeft.innerHTML = '';
    recText.innerHTML = '<div class="rec-loading">Здесь появятся рекомендации после анализа...</div>';
    monitorBtn.disabled = true;
    monitorBtn.textContent = 'В мониторинг';
    monitorBtn.classList.remove('active');
    statusEl.className = 'status';
    statusEl.style.display = 'none';
    lastResult = null;
    parseBtn.disabled = false;
    parseBtn.textContent = 'Анализировать';
}

async function handleStartMonitoring() {
    if (!lastResult) {
        showStatus('Сначала выполните анализ товара', 'error');
        return;
    }

    const own = lastResult.data.ownProduct;
    const position = own.position || 0;

    if (position <= 0) {
        showStatus('Позиция товара не определена. Невозможно поставить на мониторинг.', 'error');
        return;
    }

    monitorBtn.disabled = true;
    monitorBtn.textContent = 'Сохранение...';

    try {
        const response = await new Promise((resolve, reject) => {
            chrome.runtime.sendMessage({
                action: 'startMonitoring',
                data: {
                    productId: own.productId,
                    name: own.name,
                    marketplace: lastResult.marketplace,
                    searchQuery: lastResult.searchQuery,
                    productUrl: lastResult.url,
                    position: position
                }
            }, (response) => {
                if (chrome.runtime.lastError) {
                    reject(new Error(chrome.runtime.lastError.message));
                } else {
                    resolve(response);
                }
            });
        });

        if (!response.success) {
            throw new Error(response.error || 'Ошибка');
        }

        showStatus('Товар поставлен на ежедневный мониторинг!', 'success');
        monitorBtn.textContent = 'Добавлен';
        monitorBtn.classList.add('active');
        loadHistory();

    } catch (error) {
        showStatus(error.message, 'error');
        monitorBtn.textContent = 'В мониторинг';
    } finally {
        monitorBtn.disabled = false;
    }
}

async function checkIfMonitored(productId) {
    try {
        const response = await new Promise((resolve, reject) => {
            chrome.runtime.sendMessage({
                action: 'getHistory'
            }, (response) => {
                if (chrome.runtime.lastError) {
                    reject(new Error(chrome.runtime.lastError.message));
                } else {
                    resolve(response);
                }
            });
        });

        if (response.success) {
            const found = response.data.find(item => item.product_id === productId);
            if (found) {
                monitorBtn.textContent = 'Добавлен';
                monitorBtn.classList.add('active');
                isMonitoringOn = true;
            } else {
                monitorBtn.textContent = 'В мониторинг';
                monitorBtn.classList.remove('active');
                isMonitoringOn = false;
            }
        }
    } catch (e) {
        console.log('Ошибка проверки мониторинга:', e);
    }
}

async function loadHistory() {
    try {
        const response = await new Promise((resolve, reject) => {
            chrome.runtime.sendMessage({
                action: 'getHistory'
            }, (response) => {
                if (chrome.runtime.lastError) {
                    reject(new Error(chrome.runtime.lastError.message));
                } else {
                    resolve(response);
                }
            });
        });

        if (!response.success) {
            historyContent.innerHTML = `<div class="empty-history">${response.error || 'Ошибка загрузки'}</div>`;
            return;
        }

        if (response.data.length === 0) {
            historyContent.innerHTML = `<div class="empty-history">Нет товаров на мониторинге</div>`;
            return;
        }

        let html = '';
        response.data.forEach(item => {
            const marketplaceLabel = item.marketplace === 'wb' ? 'Wildberries' : 'Ozon';
            const lastCheck = item.last_check_at ? new Date(item.last_check_at).toLocaleString() : '—';

            html += `
                <div class="history-item" data-product-id="${item.product_id}" data-id="${item.id}">
                    <div class="h-title">
                        <span>${item.name || 'Без названия'} <span class="h-marketplace">(${marketplaceLabel})</span></span>
                        <div class="h-actions">
                            <button class="btn btn-danger btn-sm stop-monitor-btn" data-id="${item.id}" data-product-id="${item.product_id}">Отменить</button>
                        </div>
                    </div>
                    <div class="h-meta"> Поисковый запрос: "${item.search_query || '—'}"</div>
                    <div class="h-meta">Артикул: ${item.product_id} | Последняя проверка: ${lastCheck}</div>
                    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-top:2px;">
                        <span style="font-size:13px; font-weight:500; color:#495057; margin-top: 3px;">История позиций:</span>
                        <span class="h-positions" style="display:flex; flex-wrap:wrap; gap:4px;">
                            ${item.history && item.history.length > 0 ? 
                                item.history.slice(-10).map(h => 
                                    `<span class="pos ${h.position === item.current_position ? 'current' : ''}" 
                                        style="font-size:11px; padding:2px 8px; border-radius:12px; background:${h.position === item.current_position ? '#28a745' : '#e9ecef'}; color:${h.position === item.current_position ? 'white' : '#495057'};">
                                        ${h.position}
                                    </span>`
                                ).join('') : 
                                '<span style="color:#8c8f9c;font-size:11px;">Нет данных</span>'
                            }
                        </span>
                    </div>
                </div>
            `;
        });

        historyContent.innerHTML = html;

        document.querySelectorAll('.stop-monitor-btn').forEach(btn => {
            btn.addEventListener('click', async (e) => {
                const id = btn.dataset.id;
                const productId = btn.dataset.productId;
                await stopMonitoring(id, productId);
            });
        });

    } catch (error) {
        historyContent.innerHTML = `<div class="empty-history">${error.message}</div>`;
    }
}

async function stopMonitoring(id, productId) {
    if (!confirm(`Отменить мониторинг для товара ${productId}?`)) {
        return;
    }

    try {
        const response = await new Promise((resolve, reject) => {
            chrome.runtime.sendMessage({
                action: 'stopMonitoring',
                data: { id: id }
            }, (response) => {
                if (chrome.runtime.lastError) {
                    reject(new Error(chrome.runtime.lastError.message));
                } else {
                    resolve(response);
                }
            });
        });

        if (!response.success) {
            throw new Error(response.error || 'Ошибка');
        }

        showStatus(`Мониторинг для ${productId} отменен`, 'success');
        loadHistory();
        
        if (lastResult && lastResult.data.ownProduct.productId === productId) {
            monitorBtn.textContent = 'В мониторинг';
            monitorBtn.classList.remove('active');
            isMonitoringOn = false;
        }

    } catch (error) {
        showStatus(error.message, 'error');
    }
}

function toggleHistory() {
    isHistoryOpen = !isHistoryOpen;
    if (isHistoryOpen) {
        historyDropdown.classList.add('visible');
        historyToggleBtn.textContent = 'Скрыть историю';
        historyToggleBtn.classList.add('active');
        loadHistory();
    } else {
        historyDropdown.classList.remove('visible');
        historyToggleBtn.textContent = 'История мониторинга';
        historyToggleBtn.classList.remove('active');
    }
}

function renderProducts(data, marketplace, searchQuery, article) {
    const own = data.ownProduct;
    const competitors = data.competitors || [];

    let html = '';

    const positionText = own.position ? `позиция ${own.position}` : 'позиция не определена';
    html += `<div class="card">`;
    html += `<div class="card-title">СВОЙ ТОВАР <span class="position-badge">${positionText}</span></div>`;
    html += `<div class="row"><span class="label">Артикул</span><span class="value">${own.productId || '—'}</span></div>`;
    html += `<div class="row"><span class="label">Маркетплейс</span><span class="value">${marketplace === 'wb' ? 'Wildberries' : 'Ozon'}</span></div>`;
    html += `<div class="row"><span class="label">Название</span><span class="value">${own.name || '—'}</span></div>`;
    html += `<div class="row"><span class="label">Цена</span><span class="value price">${own.price ? own.price + ' ₽' : '—'}</span></div>`;
    
    const ratingDisplay = own.rating ? `${own.rating}` : '';
    if (ratingDisplay != '') {
        html += `<div class="row"><span class="label">Рейтинг</span><span class="value rating">${ratingDisplay}</span></div>`;
    }

    html += `<div class="row"><span class="label">Отзывы</span><span class="value">${own.reviews || 0}</span></div>`;
    
    if (own.image) {
        html += `<div class="row"><span class="label">Фото</span><span class="value"><a href="${own.image}" target="_blank">${own.image}</a></span></div>`;
    }
    
    if (own.description) {
        html += `<div class="row-full"><span class="label">Описание</span><span class="value">${own.description.slice(0, 200)}${own.description.length > 200 ? '...' : ''}</span></div>`;
    }
    
    const attrCount = Object.keys(own.attributes || {}).length;
    html += `<div class="row"><span class="label">Характеристики</span><span class="value">${attrCount} шт</span></div>`;
    html += `</div>`;

    html += `<div class="card">`;
    html += `<div class="card-title">КОНКУРЕНТЫ <span style="font-weight:400;color:#6c757d;font-size:12px;">${competitors.length} шт</span></div>`;
    
    if (competitors.length === 0) {
        html += `<div style="color:#8c8f9c;font-size:12px;padding:4px 0;">Конкуренты не найдены</div>`;
    } else {
        const sorted = [...competitors].sort((a, b) => (a.position || 999) - (b.position || 999));
        
        sorted.forEach((comp, i) => {
            html += `<div class="competitor">`;
            html += `<div class="comp-header">№${i + 1} — позиция ${comp.position || '?'}</div>`;
            html += `<div class="row"><span class="label">Артикул</span><span class="value">${comp.productId || '—'}</span></div>`;
            html += `<div class="row"><span class="label">Название</span><span class="value">${comp.name || '—'}</span></div>`;
            html += `<div class="row"><span class="label">Цена</span><span class="value price">${comp.price ? comp.price + ' ₽' : '—'}</span></div>`;
            
            const compRating = comp.rating ? `${comp.rating}` : '';
            if (compRating != '') {
                html += `<div class="row"><span class="label">Рейтинг</span><span class="value rating">${compRating}</span></div>`;
            }

            html += `<div class="row"><span class="label">Отзывы</span><span class="value">${comp.reviews || 0}</span></div>`;
            
            if (comp.image) {
                html += `<div class="row"><span class="label">Фото</span><span class="value"><a href="${comp.image}" target="_blank">${comp.image}</a></span></div>`;
            }
            
            if (comp.description) {
                html += `<div class="row-full"><span class="label">Описание</span><span class="value">${comp.description.slice(0, 150)}${comp.description.length > 150 ? '...' : ''}</span></div>`;
            }
            
            html += `<div class="row"><span class="label">Характеристики</span><span class="value">${Object.keys(comp.attributes || {}).length} шт</span></div>`;
            html += `</div>`;
        });
    }
    html += `</div>`;

    html += `<div class="card" style="background:#f8f9fc;">`;
    html += `<div class="total">`;
    html += `<span>Свой товар: <span>1</span></span>`;
    html += `<span>Конкуренты: <span>${competitors.length}</span></span>`;
    html += `<span>Запрос: <span>${searchQuery}</span></span>`;
    html += `</div>`;
    html += `</div>`;

    resultsLeft.innerHTML = html;
}

function renderRecommendations(recommendations) {
    if (!recommendations) {
        recText.innerHTML = '<div style="color:#6c757d;">Рекомендации не получены</div>';
        return;
    }

    let recHtml = recommendations;

    recHtml = recHtml.replace(/##\s+(.+)/g, '<h3>$1</h3>');
    recHtml = recHtml.replace(/###\s+(.+)/g, '<h4>$1</h4>');
    recHtml = recHtml.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
    recHtml = recHtml.replace(/^[\s]*[-*]\s+(.+)$/gm, '<li>$1</li>');
    recHtml = recHtml.replace(/^[\s]*(\d+)\.\s+(.+)$/gm, '<li>$1. $2</li>');
    recHtml = recHtml.replace(/((?:<li>.*<\/li>\s*)+)/g, '<ul>$1</ul>');
    recHtml = recHtml.replace(/\n/g, '<br>');
    recHtml = recHtml.replace(/(<br>\s*){3,}/g, '<br><br>');

    recText.innerHTML = recHtml;
}

function detectMarketplace(url) {
    if (url.includes('wildberries.ru')) return 'wb';
    if (url.includes('ozon.ru')) return 'ozon';
    return 'unknown';
}

function extractArticleFromUrl(url, marketplace) {
    try {
        const urlObj = new URL(url);
        const pathname = urlObj.pathname;

        if (marketplace === 'wb') {
            const match = pathname.match(/\/(?:catalog|product)\/(\d+)/);
            return match ? match[1] : null;
        }
        if (marketplace === 'ozon') {
            const match = pathname.match(/\/product\/.*?-(\d+)\//);
            return match ? match[1] : null;
        }
        return null;
    } catch (e) {
        return null;
    }
}

function showStatus(message, type = 'loading') {
    statusEl.textContent = message;
    statusEl.className = `status ${type}`;
    statusEl.style.display = 'block';
}