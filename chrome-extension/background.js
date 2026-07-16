const API_URL = 'http://localhost:8080/api';

let popupPort = null;

chrome.runtime.onConnect.addListener((port) => {
    if (port.name === 'popup') {
        popupPort = port;
        
        port.onDisconnect.addListener(() => {
            popupPort = null;
        });
    }
});

chrome.runtime.onMessage.addListener((request, sender, sendResponse) => {
    switch (request.action) {
        case 'parseProduct':
            handleParseProductStream(request.data, sendResponse);
            return true;

        case 'startMonitoring':
            handleStartMonitoring(request.data, sendResponse);
            return true;

        case 'stopMonitoring':
            handleStopMonitoring(request.data, sendResponse);
            return true;

        case 'getHistory':
            handleGetHistory(sendResponse);
            return true;

        default:
            sendResponse({ success: false, error: 'Unknown action' });
            return false;
    }
});

async function getCookiesFromTab(tabId, marketplace) {
    try {
        if (marketplace === 'ozon') {
            const cookies = await chrome.cookies.getAll({ 
                url: 'https://www.ozon.ru' 
            });
            
            const cookieMap = {};
            cookies.forEach(c => cookieMap[c.name] = c.value);
            
            if (!cookieMap['rfuid']) {
                cookieMap['rfuid'] = 'LTExMTQ0NjcxNDMsMTI0LjA0MzQ3NTI3NTE2MDc0LDE1NzQ0Mjk2OTMsLTEsLTExMDcxMDMxNDIsVzNzaWJtRnRaU0k2SWxCRVJpQldhV1YzWlhJaUxDSmtaWE5qY21sd2RHbHZiaUk2SWxCdmNuUmhZbXhsSUVSdlkzVnRaVzUwSUVadmNtMWhkQ0lzSW0xcGJXVlVlWEJsY3lJNlczc2lkSGx3WlNJNkltRndjR3hwWTJGMGFXOXVMM0JrWmlJc0luTjFabVpwZUdWeklqb2ljR1JtSW4wc2V5SjBlWEJsSWpvaWRHVjRkQzl3WkdZaUxDSnpkV1ptYVhobGN5STZJbkJrWmlKOVhYMHNleUp1WVcxbElqb2lRMmh5YjIxbElGQkVSaUJXYVdWM1pYSWlMQ0prWlhOamNtbHdkR2x2YmlJNklsQnZjblJoWW14bElFUnZZM1Z0Wlc1MElFWnZjbTFoZENJc0ltMXBiV1ZVZVhCbGN5STZXM3NpZEhsd1pTSTZJbUZ3Y0d4cFkyRjBhVzl1TDNCa1ppSXNJbk4xWm1acGVHVnpJam9pY0dSbUluMHNleUowZVhCbElqb2lkR1Y0ZEM5d1pHWWlMQ0p6ZFdabWFYaGxjeUk2SW5Ca1ppSjlYWDBzZXlKdVlXMWxJam9pUTJoeWIyMXBkVzBnVUVSR0lGWnBaWGRsY2lJc0ltUmxjMk55YVhCMGFXOXVJam9pVUc5eWRHRmliR1VnUkc5amRXMWxiblFnUm05eWJXRjBJaXdpYldsdFpWUjVjR1Z6SWpwYmV5SjBlWEJsSWpvaVlYQndiR2xqWVhScGIyNHZjR1JtSWl3aWMzVm1abWw0WlhNaU9pSndaR1lpZlN4N0luUjVjR1VpT2lKMFpYaDBMM0JrWmlJc0luTjFabVpwZUdWeklqb2ljR1JtSW4xZGZTeDdJbTVoYldVaU9pSk5hV055YjNOdlpuUWdSV1JuWlNCUVJFWWdWbWxsZDJWeUlpd2laR1Z6WTNKcGNIUnBiMjRpT2lKUWIzSjBZV0pzWlNCRWIyTjFiV1Z1ZENCR2IzSnRZWFFpTENKdGFXMWxWSGx3WlhNaU9sdDdJblI1Y0dVaU9pSmhjSEJzYVdOaGRHbHZiaTl3WkdZaUxDSnpkV1ptYVhobGN5STZJbkJrWmlKOUxIc2lkSGx3WlNJNkluUmxlSFF2Y0dSbUlpd2ljM1ZtWm1sNFpYTWlPaUp3WkdZaWZWMTlMSHNpYm1GdFpTSTZJbGRsWWt0cGRDQmlkV2xzZEMxcGJpQlFSRVlpTENKa1pYTmpjbWx3ZEdsdmJpSTZJbEJ2Y25SaFlteGxJRVJ2WTNWdFpXNTBJRVp2Y20xaGRDSXNJbTFwYldWVWVYQmxjeUk2VzNzaWRIbHdaU0k2SW1Gd2NHeHBZMkYwYVc5dUwzQmtaaUlzSW5OMVptWnBlR1Z6SWpvaWNHUm1JbjBzZXlKMGVYQmxJam9pZEdWNGRDOXdaR1lpTENKemRXWm1hWGhsY3lJNkluQmtaaUo5WFgxZCxXeUp5ZFMxU1ZTSmQsMCwxLDAsMjQsMjM3NDE1OTMwLDE2LDIyNzEyNjUyMCwwLDEsMCwtNDkxMjc1NTIzLFIyOXZaMnhsSUVsdVl5NGdUbVYwYzJOaGNHVWdSMlZqYTI4Z1YybHVNeklnTlM0d0lDaFhhVzVrYjNkeklFNVVJREV3TGpBN0lGZHBialkwT3lCNE5qUXBJRUZ3Y0d4bFYyVmlTMmwwTHpVek55NHpOaUFvUzBoVVRVd3NJR3hwYTJVZ1IyVmphMjhwSUVOb2NtOXRaUzh4TlRBdU1DNHdMakFnVTJGbVlYSnBMelV6Tnk0ek5pQXlNREF6TURFd055Qk5iM3BwYkd4aCxleUpqYUhKdmJXVWlPbnNpWVhCd0lqcDdJbWx6U1c1emRHRnNiR1ZrSWpwbVlXeHpaU3dpU1c1emRHRnNiRk4wWVhSbElqcDdJa1JKVTBGQ1RFVkVJam9pWkdsellXSnNaV1FpTENKSlRsTlVRVXhNUlVRaU9pSnBibk4wWVd4c1pXUWlMQ0pPVDFSZlNVNVRWRUZNVEVWRUlqb2libTkwWDJsdWMzUmhiR3hsWkNKOUxDSlNkVzV1YVc1blUzUmhkR1VpT25zaVEwRk9UazlVWDFKVlRpSTZJbU5oYm01dmRGOXlkVzRpTENKU1JVRkVXVjlVVDE5U1ZVNGlPaUp5WldGa2VWOTBiMTl5ZFc0aUxDSlNWVTVPU1U1SElqb2ljblZ1Ym1sdVp5SjlmWDE5LDY1LC0xNzcwMjc2NTM1LDEsMSwtMSwxNjk5OTU0ODg3LDE2OTk5NTQ4ODcsMjEyMTgwMjgxMiw0';
            }
            if (!cookieMap['xcid']) {
                cookieMap['xcid'] = 'f8435d3b64a98f0aabbb0bbaf25458bc';
            }
            if (!cookieMap['abt_data']) {
                cookieMap['abt_data'] = '7.1AUrZg2YDb6xbeD388WBNRaSTL4Sd9LuUKNLjGn3ZAHdOtUCrRUVYjTWPFRLOMeYIDo8SXQsMi8tCDQdJOyVchEuAvH1QZOwXs6grzuMJUcOcDFOTQUzo2ZF0QJTyWrxL7bZU3qZKc4UNBfCvUis505jgC3_TphD_eWQowDZhuVZrJ7IEb2R1DgYqkEXzl-6tTOiuvr5lszCv70jIN9ljt1jwk3RUdaERNbWXDeAUofHO5U8L5DmB5q9qtdPV5iBiwiRE_8togpHUtJdDr7Jco4vEhJ0nNFNVodybvjDovpEsIBGffqcmwXRP3T8J2i21Y9itlxa0iWWp-gaBJktOR6jMsixzemdF5Ys9mr9asApA8ox4k8-WiKWAL0nB00MQQF9_XQml41POob8UugMFQeBNYnr8xgcY2RcBbQ7iwsDMmIXAyLSn0LZIeJZfSpuHoIZzGA4zAJeDTBPrHZVudFhZck0VuwabgySWKzbHsylF_953MeONgvnfyeAtZ8EdLKb9urNyqxw6m9DN9kMgcVYC5W9zHY5yTyHJTSGh98og0nBesLBPjQevTUSJb4BhLtMyaLXASMWgQQL19U45NMMT4FTb6M-GpczY6qX_nvmh--MGmeaphW38FsBQHjcqGcEOGpPF6EP7nHYR4zSkL4bKOpV3YG3RVBfAwi9CMZFjjOOQ0i2l8JapQ';
            }
            if (!cookieMap['guest']) {
                cookieMap['guest'] = 'true';
            }
            
            const cookieString = Object.entries(cookieMap)
                .map(([name, value]) => `${name}=${value}`)
                .join('; ');
            
            return cookieString;
        }
        
        const url = 'https://www.wildberries.ru';
        const cookies = await chrome.cookies.getAll({ url: url });
        const cookieString = cookies.map(c => `${c.name}=${c.value}`).join('; ');
        return cookieString;
    } catch (error) {
        return null;
    }
}

async function handleParseProductStream(data, sendResponse) {
    try {
        const { url, searchQuery, tabId } = data;
        
        const marketplace = detectMarketplace(url);
        if (marketplace === 'unknown') {
            sendResponse({ success: false, error: 'Неизвестный маркетплейс' });
            return;
        }

        const article = extractArticle(url, marketplace);
        if (!article) {
            sendResponse({ success: false, error: 'Не удалось извлечь артикул' });
            return;
        }

        const cookies = await getCookiesFromTab(tabId, marketplace);
        
        if (!cookies) {
            sendResponse({ 
                success: false, 
                error: 'Не удалось получить куки. Откройте страницу маркетплейса и обновите расширение.'
            });
            return;
        }

        const userAgent = navigator.userAgent || 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/148.0.0.0 YaBrowser/26.6.0.0 Safari/537.36';
        const endpoint = marketplace === 'wb' ? '/parser/wb' : '/parser/ozon';
        
        const response = await fetch(`${API_URL}${endpoint}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                article: parseInt(article),
                query: searchQuery,
                cookies: cookies,
                userAgent: userAgent,
                marketplace: marketplace
            })
        });

        if (!response.ok) {
            const errorText = await response.text();
            if (popupPort) {
                popupPort.postMessage({ 
                    type: 'sse-event', 
                    event: 'error', 
                    data: `Бэкенд вернул ошибку: ${response.status} - ${errorText}` 
                });
            }
            sendResponse({ success: false, error: `Бэкенд вернул ошибку: ${response.status} - ${errorText}` });
            return;
        }

        const reader = response.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';

        while (true) {
            const { done, value } = await reader.read();
            if (done) break;

            buffer += decoder.decode(value, { stream: true });
            const lines = buffer.split('\n');
            buffer = lines.pop() || '';

            let currentEvent = '';
            
            for (const line of lines) {
                if (line.startsWith('event: ')) {
                    currentEvent = line.replace('event: ', '').trim();
                } else if (line.startsWith('data: ')) {
                    try {
                        const data = JSON.parse(line.replace('data: ', ''));
                        
                        if (popupPort) {
                            popupPort.postMessage({ 
                                type: 'sse-event', 
                                event: currentEvent, 
                                data: data 
                            });
                        } else {
                            console.warn('Popup порт не активен, сообщение потеряно');
                        }
                        
                    } catch (e) {
                        console.error('Ошибка парсинга SSE:', e);
                    }
                }
            }
        }

        if (popupPort) {
            popupPort.postMessage({ type: 'sse-close' });
        }

    } catch (error) {
        if (popupPort) {
            popupPort.postMessage({ 
                type: 'sse-event', 
                event: 'error', 
                data: error.message || 'Неизвестная ошибка' 
            });
        }
        sendResponse({ success: false, error: error.message });
    }
}

async function handleStartMonitoring(data, sendResponse) {
    try {
        const response = await fetch(`${API_URL}/monitoring/start`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        });

        const result = await response.json();
        sendResponse(result);
    } catch (error) {
        sendResponse({ success: false, error: error.message });
    }
}

async function handleStopMonitoring(data, sendResponse) {
    try {
        const { id } = data;
        const response = await fetch(`${API_URL}/monitoring/stop/${id}`, {
            method: 'DELETE'
        });

        const result = await response.json();
        sendResponse(result);
    } catch (error) {
        sendResponse({ success: false, error: error.message });
    }
}

async function handleGetHistory(sendResponse) {
    try {
        const response = await fetch(`${API_URL}/monitoring/history`);
        const result = await response.json();
        sendResponse(result);
    } catch (error) {
        sendResponse({ success: false, error: error.message });
    }
}

function detectMarketplace(url) {
    if (url.includes('wildberries.ru')) return 'wb';
    if (url.includes('ozon.ru')) return 'ozon';
    return 'unknown';
}

function extractArticle(url, marketplace) {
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