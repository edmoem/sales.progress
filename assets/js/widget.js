document.addEventListener('DOMContentLoaded', function() {
    'use strict';

    // Конфигурация
    const CONFIG = {
        AJAX_URL: '/local/modules/sales.progress/ajax.php',
        CHECK_INTERVAL: 500,
        MAX_ATTEMPTS: 10,
        UPDATE_INTERVAL: 30000, // Обновление данных каждые 30 секунд
        CACHE_KEY: 'sales_progress_widget_data',
        CACHE_TTL: 60000 // TTL кэша 1 минута
    };

    let widgetAdded = false;
    let attempts = 0;
    let isProcessing = false;
    let updateTimer = null;
    let currentWidgetElement = null;
    let lastUpdateTime = 0;

    // Основная функция добавления виджета
    function addSalesProgressWidget() {
        if (widgetAdded || isProcessing) {
            return;
        }

        isProcessing = true;

        // Ищем выпадающее меню профиля
        const avatarMenu = findAvatarDropdown();
        if (!avatarMenu) {
            isProcessing = false;
            return;
        }

        // Проверяем, не добавлен ли уже виджет
        if (avatarMenu.querySelector('.sales-progress-widget')) {
            widgetAdded = true;
            currentWidgetElement = avatarMenu.querySelector('.sales-progress-widget');
            // Устанавливаем обработчик для кнопки глазика если его нет
            const eyeToggle = currentWidgetElement.querySelector('.sales-progress-widget__eye-toggle');
            if (eyeToggle && !eyeToggle.hasAttribute('data-handler-set')) {
                setupSalaryToggle(currentWidgetElement);
                eyeToggle.setAttribute('data-handler-set', 'true');
            }
            updateWidgetData();
            isProcessing = false;
            return;
        }

        // Загружаем и вставляем виджет
        loadWidgetData()
            .then(data => {
                if (data && data.success) {
                    const widgetHtml = data.isAdminWidget
                        ? createAdminWidgetHtml(data.data)
                        : createWidgetHtml(data.data);
                    insertWidget(avatarMenu, widgetHtml);
                    widgetAdded = true;
                    currentWidgetElement = avatarMenu.querySelector('.sales-progress-widget');

                    // Добавляем обработчики для эмодзи после вставки
                    if (data.isAdminWidget) {
                        // Даём время DOM обновиться
                        setTimeout(() => {
                            const widget = document.querySelector('.sales-progress-widget--admin');
                            if (widget) {
                                setupEmojiSelectors(widget);
                            }
                        }, 100);
                    }

                    // Запускаем автоматическое обновление
                    startAutoUpdate();
                } else if (data && data.error === 'Widget disabled for user') {
                    // Виджет отключен для пользователя - не показываем ошибку
                    widgetAdded = true; // Останавливаем попытки добавления
                }
            })
            .catch(err => {
                // Ошибка загрузки виджета - игнорируем в продакшене
            })
            .finally(() => {
                isProcessing = false;
            });
    }

    // Обновление данных виджета без перерисовки
    function updateWidgetData() {
        if (!currentWidgetElement) {
            return;
        }

        const now = Date.now();
        // Проверяем, не слишком ли часто обновляемся
        if (now - lastUpdateTime < 5000) {
            return;
        }
        lastUpdateTime = now;

        loadWidgetData(true) // force update
            .then(data => {
                if (data && data.success) {
                    updateWidgetContent(currentWidgetElement, data.data);
                    // Убеждаемся, что обработчик кнопки глазика установлен
                    if (!currentWidgetElement.querySelector('.sales-progress-widget__eye-toggle').hasAttribute('data-handler-set')) {
                        setupSalaryToggle(currentWidgetElement);
                        currentWidgetElement.querySelector('.sales-progress-widget__eye-toggle').setAttribute('data-handler-set', 'true');
                    }

                    // Обновляем время последнего обновления
                    const updateTimeEl = currentWidgetElement.querySelector('.sales-progress-widget__update-time');
                    if (updateTimeEl) {
                        updateTimeEl.textContent = 'Обновлено: ' + data.data.lastUpdate;
                    }
                } else if (data && data.error === 'Widget disabled for user') {
                    // Виджет был отключен - останавливаем обновления и удаляем виджет
                    if (currentWidgetElement && currentWidgetElement.parentNode) {
                        currentWidgetElement.parentNode.removeChild(currentWidgetElement);
                    }
                    stopAutoUpdate();
                    widgetAdded = false;
                    currentWidgetElement = null;
                }
            })
            .catch(err => {
                // Ошибка обновления данных - игнорируем в продакшене
            });
    }

    // Обновление содержимого виджета без полной перерисовки
    function updateWidgetContent(widgetElement, data) {
        // Обновляем новые блоки личного результата и примерной зарплаты
        const personalResultEl = widgetElement.querySelector('.sales-progress-widget__summary-item--result .sales-progress-widget__summary-value');
        if (personalResultEl) {
            personalResultEl.textContent = `${formatNumber(data.personal.current)} ₽`;
        }

        const estimatedSalaryEl = widgetElement.querySelector('.sales-progress-widget__salary-value');
        if (estimatedSalaryEl) {
            const estimatedSalary = calculateEstimatedSalary(data.personal, data.company, data.salaryParams);
            const formattedSalary = `${formatNumber(estimatedSalary)} ₽`;

            // Всегда обновляем значение и атрибут data-value
            estimatedSalaryEl.setAttribute('data-value', formattedSalary);
            estimatedSalaryEl.textContent = formattedSalary;
        }

        // Обновляем план компании
        const companyProgress = widgetElement.querySelector('.sales-progress-widget__progress-item');
        if (companyProgress) {
            const valueEl = companyProgress.querySelector('.sales-progress-widget__progress-value');
            if (valueEl) {
                valueEl.textContent = `${formatNumber(data.company.current)} / ${formatNumber(data.company.plan)} ₽`;
            }

            const fillEl = companyProgress.querySelector('.sales-progress-widget__progress-fill');
            if (fillEl) {
                fillEl.style.width = Math.min(data.company.percent, 100) + '%';
                const percentEl = fillEl.querySelector('.sales-progress-widget__progress-percent');
                if (percentEl) {
                    percentEl.textContent = data.company.percent + '%';
                }

                // Обновляем класс цвета
                fillEl.className = 'sales-progress-widget__progress-fill ' + getProgressColorClass(data.company.percent, false);
            }
        }

        // Обновляем месяц если нужно
        const titleEl = widgetElement.querySelector('.sales-progress-widget__title');
        if (titleEl && data.month) {
            titleEl.textContent = 'Прогресс продаж за ' + data.month;
        }
    }

    // Автоматическое обновление данных
    function startAutoUpdate() {
        // Останавливаем предыдущий таймер если есть
        if (updateTimer) {
            clearInterval(updateTimer);
        }

        // Запускаем новый таймер обновления
        updateTimer = setInterval(() => {
            if (currentWidgetElement && isElementVisible(currentWidgetElement)) {
                updateWidgetData();
            }
        }, CONFIG.UPDATE_INTERVAL);
    }

    function stopAutoUpdate() {
        if (updateTimer) {
            clearInterval(updateTimer);
            updateTimer = null;
        }
    }

    // Поиск выпадающего меню профиля
    function findAvatarDropdown() {
        // Точный селектор для меню профиля
        const avatarPopup = document.querySelector('#bx-avatar-header-popup.popup-window.intranet-avatar-widget-base-popup.--open');

        if (avatarPopup && isVisible(avatarPopup)) {
            const content = avatarPopup.querySelector('.ui-popupcomponentmaker__content');
            if (content) {
                return content;
            }
        }

        // Альтернативные селекторы
        const fallbackSelectors = [
            '.popup-window.intranet-avatar-widget-base-popup.--open .ui-popupcomponentmaker__content',
            '.popup-window[id*="bx-avatar"].--open .ui-popupcomponentmaker__content',
            '.ui-popupcomponentmaker.--open .ui-popupcomponentmaker__content'
        ];

        for (const selector of fallbackSelectors) {
            const element = document.querySelector(selector);
            if (element && isVisible(element)) {
                return element;
            }
        }

        return null;
    }

    // Проверка видимости элемента
    function isVisible(element) {
        const rect = element.getBoundingClientRect();
        const style = window.getComputedStyle(element);
        return rect.width > 0 && rect.height > 0 &&
               style.display !== 'none' &&
               style.visibility !== 'hidden' &&
               style.opacity !== '0';
    }

    function isElementVisible(element) {
        return element && element.offsetParent !== null;
    }

    // Загрузка данных виджета с кэшированием
    function loadWidgetData(forceUpdate = false) {
        // Проверяем локальный кэш если не требуется принудительное обновление
        if (!forceUpdate) {
            const cachedData = getCachedData();
            if (cachedData) {
                return Promise.resolve(cachedData);
            }
        }

        return fetch(CONFIG.AJAX_URL, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: 'action=get_widget_data' + (forceUpdate ? '&force_update=Y' : '')
        })
        .then(response => {
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }
            return response.json();
        })
        .then(data => {
            // Сохраняем в локальный кэш
            if (data && data.success) {
                setCachedData(data);
            }
            return data;
        });
    }

    // Работа с локальным кэшем
    function getCachedData() {
        try {
            const cached = localStorage.getItem(CONFIG.CACHE_KEY);
            if (cached) {
                const data = JSON.parse(cached);
                if (data.timestamp && Date.now() - data.timestamp < CONFIG.CACHE_TTL) {
                    return data.payload;
                }
            }
        } catch (e) {
            // Ошибка чтения кэша - игнорируем
        }
        return null;
    }

    function setCachedData(data) {
        try {
            localStorage.setItem(CONFIG.CACHE_KEY, JSON.stringify({
                timestamp: Date.now(),
                payload: data
            }));
        } catch (e) {
            // Ошибка записи в кэш - игнорируем
        }
    }

    // Определение цвета в зависимости от процента выполнения
    function getProgressColorClass(percent, isPersonal = true) {
        if (percent >= 100) return 'sales-progress-widget__progress-fill--excellent';
        if (percent >= 75) return 'sales-progress-widget__progress-fill--high';
        if (percent >= 50) return 'sales-progress-widget__progress-fill--medium';
        if (percent >= 25) return 'sales-progress-widget__progress-fill--low';
        return isPersonal ? 'sales-progress-widget__progress-fill--personal' : 'sales-progress-widget__progress-fill--company';
    }

    // Создание HTML виджета
    function createWidgetHtml(data) {
        const personalColorClass = getProgressColorClass(data.personal.percent, true);
        const companyColorClass = getProgressColorClass(data.company.percent, false);

        // Вычисляем примерную зарплату на основе формулы UBI
        const estimatedSalary = calculateEstimatedSalary(data.personal, data.company, data.salaryParams);

        // Определяем, показывать ли блок зарплаты
        const showSalary = !data.excludedFromCalc;

        // Строим HTML для блоков результата и зарплаты
        let summaryRowHtml = '';
        if (showSalary) {
            // Показываем оба блока
            summaryRowHtml = `
                <div class="sales-progress-widget__summary-row">
                    <div class="sales-progress-widget__summary-item sales-progress-widget__summary-item--result">
                        <div class="sales-progress-widget__summary-label">Личный результат</div>
                        <div class="sales-progress-widget__summary-value">${formatNumber(data.personal.current)} ₽</div>
                    </div>
                    <div class="sales-progress-widget__summary-item sales-progress-widget__summary-item--salary">
                        <div class="sales-progress-widget__summary-label">
                            Примерная зарплата
                            <button class="sales-progress-widget__eye-toggle" data-visible="false" title="Показать зарплату">
                                <svg class="sales-progress-widget__eye-icon" width="12" height="12" viewBox="0 0 24 24" fill="currentColor">
                                    <path class="eye-open" d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/>
                                    <path class="eye-closed" d="M12 7c2.76 0 5 2.24 5 5 0 .65-.13 1.26-.36 1.83l2.92 2.92c1.51-1.26 2.7-2.89 3.43-4.75-1.73-4.39-6-7.5-11-7.5-1.4 0-2.74.25-3.98.7l2.16 2.16C10.74 7.13 11.35 7 12 7zM2 4.27l2.28 2.28.46.46C3.08 8.3 1.78 10.02 1 12c1.73 4.39 6 7.5 11 7.5 1.55 0 3.03-.3 4.38-.84l.42.42L19.73 22 21 20.73 3.27 3 2 4.27zM7.53 9.8l1.55 1.55c-.05.21-.08.43-.08.65 0 1.66 1.34 3 3 3 .22 0 .44-.03.65-.08l1.55 1.55c-.67.33-1.41.53-2.2.53-2.76 0-5-2.24-5-5 0-.79.2-1.53.53-2.2zm4.31-.78l3.15 3.15.02-.16c0-1.66-1.34-3-3-3l-.17.01z"/>
                                </svg>
                            </button>
                        </div>
                        <div class="sales-progress-widget__summary-value sales-progress-widget__salary-value salary-hidden" data-value="${formatNumber(estimatedSalary)} ₽">${formatNumber(estimatedSalary)} ₽</div>
                    </div>
                </div>`;
        } else {
            // Показываем только результат (на всю ширину)
            summaryRowHtml = `
                <div class="sales-progress-widget__summary-row">
                    <div class="sales-progress-widget__summary-item sales-progress-widget__summary-item--result" style="flex: 1;">
                        <div class="sales-progress-widget__summary-label">Личный результат</div>
                        <div class="sales-progress-widget__summary-value">${formatNumber(data.personal.current)} ₽</div>
                    </div>
                </div>`;
        }

        return `
            <div class="ui-popupcomponentmaker__content--section sales-progress-widget-section">
                <div class="ui-popupcomponentmaker__content--section-item">
                    <div class="sales-progress-widget">
                        <div class="sales-progress-widget__header">
                            <svg class="sales-progress-widget__icon" width="16" height="16" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M16 6l2.29 2.29-4.88 4.88-4-4L2 16.59 3.41 18l6-6 4 4 6.3-6.29L22 12V6z"/>
                            </svg>
                            <span class="sales-progress-widget__title">Прогресс продаж за ${data.month}</span>
                        </div>

                        ${summaryRowHtml}

                        <div class="sales-progress-widget__progress-item">
                            <div class="sales-progress-widget__progress-label">
                                <span>Общий план компании</span>
                                <span class="sales-progress-widget__progress-value">
                                    ${formatNumber(data.company.current)} / ${formatNumber(data.company.plan)} ₽
                                </span>
                            </div>
                            <div class="sales-progress-widget__progress-bar">
                                <div class="sales-progress-widget__progress-fill ${companyColorClass}"
                                     style="width: ${Math.min(data.company.percent, 100)}%">
                                    <span class="sales-progress-widget__progress-percent">${data.company.percent}%</span>
                                </div>
                            </div>
                        </div>

                        ${data.lastUpdate ? `<div class="sales-progress-widget__update-time">Обновлено: ${data.lastUpdate}</div>` : ''}
                    </div>
                </div>
            </div>
        `;
    }

    // Создание HTML административного виджета
    function createAdminWidgetHtml(data) {
        const companyColorClass = getProgressColorClass(data.company.percent, false);

        // Вычисляем примерную зарплату
        const estimatedSalary = calculateEstimatedSalary(data.personal, data.company, data.salaryParams);

        let usersHtml = '';
        if (data.users && data.users.length > 0) {
            usersHtml = data.users.map(user => {
                const userColorClass = getProgressColorClass(user.percent, true);
                const currentEmoji = user.emoji || '';
                const displayText = currentEmoji || 'Реакция';
                return `
                    <div class="sales-progress-widget__user-item">
                        <div class="sales-progress-widget__user-header">
                            <div class="sales-progress-widget__user-name-block">
                                <span class="sales-progress-widget__user-name">${user.userName}</span>
                                <div class="sales-progress-widget__emoji-selector">
                                    <button class="sales-progress-widget__emoji-button" data-user-id="${user.userId}" title="Реакция">
                                        ${displayText}
                                    </button>
                                    <div class="sales-progress-widget__emoji-dropdown">
                                        <button class="sales-progress-widget__emoji-option" data-emoji="😱">😱</button>
                                        <button class="sales-progress-widget__emoji-option" data-emoji="🤥">🤥</button>
                                        <button class="sales-progress-widget__emoji-option" data-emoji="🤡">🤡</button>
                                        <button class="sales-progress-widget__emoji-option" data-emoji="🚑">🚑</button>
                                        <button class="sales-progress-widget__emoji-option" data-emoji="🤮">🤮</button>
                                        <button class="sales-progress-widget__emoji-option" data-emoji="👍">👍</button>
                                        <button class="sales-progress-widget__emoji-option" data-emoji="💩">💩</button>
                                        <button class="sales-progress-widget__emoji-option" data-emoji="🔥">🔥</button>
                                    </div>
                                </div>
                            </div>
                            <span class="sales-progress-widget__user-value">${formatNumber(user.current)} / ${formatNumber(user.plan)} ₽</span>
                        </div>
                        <div class="sales-progress-widget__progress-bar sales-progress-widget__progress-bar--small">
                            <div class="sales-progress-widget__progress-fill ${userColorClass}"
                                 style="width: ${Math.min(user.percent, 100)}%">
                                <span class="sales-progress-widget__progress-percent">${user.percent}%</span>
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
        } else {
            usersHtml = '<div class="sales-progress-widget__no-users">Нет других пользователей с включенным виджетом</div>';
        }

        return `
            <div class="ui-popupcomponentmaker__content--section sales-progress-widget-section">
                <div class="ui-popupcomponentmaker__content--section-item">
                    <div class="sales-progress-widget sales-progress-widget--admin">
                        <div class="sales-progress-widget__header">
                            <svg class="sales-progress-widget__icon" width="16" height="16" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M16 6l2.29 2.29-4.88 4.88-4-4L2 16.59 3.41 18l6-6 4 4 6.3-6.29L22 12V6z"/>
                            </svg>
                            <span class="sales-progress-widget__title">Прогресс продаж за ${data.month}</span>
                        </div>

                        <!-- Компактные блоки: личный результат и примерная зарплата -->
                        <div class="sales-progress-widget__summary-row">
                            <div class="sales-progress-widget__summary-item sales-progress-widget__summary-item--result">
                                <div class="sales-progress-widget__summary-label">Личный результат</div>
                                <div class="sales-progress-widget__summary-value">${formatNumber(data.personal.current)} ₽</div>
                            </div>
                            <div class="sales-progress-widget__summary-item sales-progress-widget__summary-item--salary">
                                <div class="sales-progress-widget__summary-label">
                                    Примерная зарплата
                                    <button class="sales-progress-widget__eye-toggle" data-visible="false" title="Показать зарплату">
                                        <svg class="sales-progress-widget__eye-icon" width="12" height="12" viewBox="0 0 24 24" fill="currentColor">
                                            <path class="eye-open" d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/>
                                            <path class="eye-closed" d="M12 7c2.76 0 5 2.24 5 5 0 .65-.13 1.26-.36 1.83l2.92 2.92c1.51-1.26 2.7-2.89 3.43-4.75-1.73-4.39-6-7.5-11-7.5-1.4 0-2.74.25-3.98.7l2.16 2.16C10.74 7.13 11.35 7 12 7zM2 4.27l2.28 2.28.46.46C3.08 8.3 1.78 10.02 1 12c1.73 4.39 6 7.5 11 7.5 1.55 0 3.03-.3 4.38-.84l.42.42L19.73 22 21 20.73 3.27 3 2 4.27zM7.53 9.8l1.55 1.55c-.05.21-.08.43-.08.65 0 1.66 1.34 3 3 3 .22 0 .44-.03.65-.08l1.55 1.55c-.67.33-1.41.53-2.2.53-2.76 0-5-2.24-5-5 0-.79.2-1.53.53-2.2zm4.31-.78l3.15 3.15.02-.16c0-1.66-1.34-3-3-3l-.17.01z"/>
                                        </svg>
                                    </button>
                                </div>
                                <div class="sales-progress-widget__summary-value sales-progress-widget__salary-value salary-hidden" data-value="${formatNumber(estimatedSalary)} ₽">${formatNumber(estimatedSalary)} ₽</div>
                            </div>
                        </div>

                        <div class="sales-progress-widget__progress-item">
                            <div class="sales-progress-widget__progress-label">
                                <span>Общий план компании</span>
                                <span class="sales-progress-widget__progress-value">
                                    ${formatNumber(data.company.current)} / ${formatNumber(data.company.plan)} ₽
                                </span>
                            </div>
                            <div class="sales-progress-widget__progress-bar">
                                <div class="sales-progress-widget__progress-fill ${companyColorClass}"
                                     style="width: ${Math.min(data.company.percent, 100)}%">
                                    <span class="sales-progress-widget__progress-percent">${data.company.percent}%</span>
                                </div>
                            </div>
                        </div>

                        <div class="sales-progress-widget__users-list">
                            ${usersHtml}
                        </div>

                        ${data.lastUpdate ? `<div class="sales-progress-widget__update-time">Обновлено: ${data.lastUpdate}</div>` : ''}
                    </div>
                </div>
            </div>
        `;
    }

    // Расчет примерной зарплаты на основе формулы UBI
    function calculateEstimatedSalary(personalData, companyData, salaryParams) {
        // Параметры расчета (используем из сервера или дефолтные)
        const PARAMS = salaryParams || {
            BASE_SALARY: 100000,           // Фиксированный оклад
            PLAN_PER_MANAGER: 2000000,     // План на одного менеджера
            BANK_PLAN_ACHIEVED: 180000,    // Банк при выполнении плана (не используется)
            BANK_PLAN_NOT_ACHIEVED: 150000, // Банк при недовыполнении
            RATE_PLAN: 0.03,               // Ставка при выполнении плана (3%)
            RATE_OVER_PLAN: 0.02,          // Ставка сверх плана (2%)
            MANAGERS_COUNT: 3               // Количество менеджеров в отделе
        };

        // Если нет данных компании, используем только личные
        if (!companyData) {
            companyData = {
                plan: PARAMS.PLAN_PER_MANAGER * PARAMS.MANAGERS_COUNT,
                current: personalData.current * PARAMS.MANAGERS_COUNT, // Приблизительная оценка
                percent: personalData.percent
            };
        }

        // 1. Рассчитываем план и факт отдела
        const departmentPlan = companyData.plan || (PARAMS.PLAN_PER_MANAGER * PARAMS.MANAGERS_COUNT);
        const departmentFact = companyData.current || 0;

        // 2. Рассчитываем премию на весь отдел
        let departmentBonus = 0;

        if (departmentPlan > 0) {
            if (departmentFact >= departmentPlan) {
                // План выполнен или перевыполнен
                departmentBonus = departmentPlan * PARAMS.RATE_PLAN +
                                 (departmentFact - departmentPlan) * PARAMS.RATE_OVER_PLAN;
            } else {
                // План недовыполнен
                const completionRatio = departmentFact / departmentPlan;
                departmentBonus = PARAMS.BANK_PLAN_NOT_ACHIEVED * completionRatio;
            }
        }

        // 3. Рассчитываем долю сотрудника в отделе
        const employeeShare = departmentFact > 0 ? personalData.current / departmentFact : 0;

        // 4. Рассчитываем личную премию
        const personalBonus = departmentBonus * employeeShare;

        // 5. Итоговая зарплата = Оклад + Премия
        const totalSalary = PARAMS.BASE_SALARY + personalBonus;

        return Math.round(totalSalary);
    }

    // Форматирование чисел
    function formatNumber(num) {
        return new Intl.NumberFormat('ru-RU').format(num);
    }

    // Вставка виджета в меню
    function insertWidget(container, widgetHtml) {
        const tempDiv = document.createElement('div');
        tempDiv.innerHTML = widgetHtml;

        // Ищем секцию с кнопкой "Начать рабочий день"
        const workTimeSection = container.querySelector('.ui-popupcomponentmaker__content--section');

        if (workTimeSection && workTimeSection.querySelector('.timeman-work-time-button')) {
            workTimeSection.parentNode.insertBefore(tempDiv.firstElementChild, workTimeSection.nextSibling);
        } else {
            const firstSection = container.querySelector('.ui-popupcomponentmaker__content--section');
            if (firstSection) {
                firstSection.parentNode.insertBefore(tempDiv.firstElementChild, firstSection.nextSibling);
            } else {
                container.insertBefore(tempDiv.firstElementChild, container.firstChild);
            }
        }

        // Подключаем стили
        loadStyles();

        // Добавляем обработчик для кнопки показа/скрытия зарплаты
        setupSalaryToggle(tempDiv.firstElementChild);
    }

    // Настройка переключателя показа/скрытия зарплаты
    function setupSalaryToggle(widgetElement) {
        const eyeToggle = widgetElement.querySelector('.sales-progress-widget__eye-toggle');
        const salaryValue = widgetElement.querySelector('.sales-progress-widget__salary-value');

        if (eyeToggle && salaryValue) {
            eyeToggle.setAttribute('data-handler-set', 'true');
            eyeToggle.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();

                const isVisible = eyeToggle.getAttribute('data-visible') === 'true';

                if (isVisible) {
                    // Скрываем зарплату (добавляем блюр)
                    salaryValue.classList.add('salary-hidden');
                    eyeToggle.setAttribute('data-visible', 'false');
                    eyeToggle.setAttribute('title', 'Показать зарплату');
                    eyeToggle.classList.remove('visible');
                } else {
                    // Показываем зарплату (убираем блюр)
                    salaryValue.classList.remove('salary-hidden');
                    eyeToggle.setAttribute('data-visible', 'true');
                    eyeToggle.setAttribute('title', 'Скрыть зарплату');
                    eyeToggle.classList.add('visible');
                }
            });
        }
    }

    // Настройка селекторов эмодзи
    function setupEmojiSelectors(widgetElement) {
        if (!widgetElement) {
            return;
        }

        const emojiButtons = widgetElement.querySelectorAll('.sales-progress-widget__emoji-button');

        emojiButtons.forEach((button, index) => {
            button.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();

                const dropdown = this.nextElementSibling;
                if (!dropdown) {
                    return;
                }

                const isOpen = dropdown.classList.contains('open');

                // Закрываем все другие открытые дропдауны
                widgetElement.querySelectorAll('.sales-progress-widget__emoji-dropdown.open').forEach(d => {
                    if (d !== dropdown) {
                        d.classList.remove('open');
                    }
                });

                // Переключаем текущий дропдаун
                if (isOpen) {
                    dropdown.classList.remove('open');
                } else {
                    dropdown.classList.add('open');
                }
            });
        });

        const emojiOptions = widgetElement.querySelectorAll('.sales-progress-widget__emoji-option');

        emojiOptions.forEach(option => {
            option.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();

                const emoji = this.getAttribute('data-emoji');
                const emojiSelector = this.closest('.sales-progress-widget__emoji-selector');
                if (!emojiSelector) return;

                const emojiButton = emojiSelector.querySelector('.sales-progress-widget__emoji-button');
                if (!emojiButton) return;

                const userId = emojiButton.getAttribute('data-user-id');

                // Показываем эмодзи на весь экран
                showFullscreenEmoji(emoji);

                // Сохраняем эмодзи в базу данных
                saveUserEmoji(userId, emoji, emojiButton);

                // Закрываем дропдаун
                const dropdown = this.closest('.sales-progress-widget__emoji-dropdown');
                if (dropdown) {
                    dropdown.classList.remove('open');
                }
            });
        });

        // Закрываем дропдауны при клике вне их
        const clickHandler = function(e) {
            if (!e.target.closest('.sales-progress-widget__emoji-selector')) {
                widgetElement.querySelectorAll('.sales-progress-widget__emoji-dropdown.open').forEach(d => {
                    d.classList.remove('open');
                });
            }
        };

        document.addEventListener('click', clickHandler);
    }

    // Показ эмодзи на весь экран
    function showFullscreenEmoji(emoji) {
        const overlay = document.createElement('div');
        overlay.className = 'sales-progress-emoji-fullscreen';
        overlay.innerHTML = `<div class="sales-progress-emoji-fullscreen__emoji">${emoji}</div>`;

        document.body.appendChild(overlay);

        // Добавляем анимацию появления
        setTimeout(() => {
            overlay.classList.add('visible');
        }, 10);

        // Удаляем через 2 секунды
        setTimeout(() => {
            overlay.classList.remove('visible');
            setTimeout(() => {
                overlay.remove();
            }, 300);
        }, 2000);

        // Также удаляем по клику
        overlay.addEventListener('click', function() {
            overlay.classList.remove('visible');
            setTimeout(() => {
                overlay.remove();
            }, 300);
        });
    }

    // Сохранение эмодзи пользователя
    function saveUserEmoji(userId, emoji, buttonElement) {
        fetch(CONFIG.AJAX_URL, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: `action=set_user_emoji&target_user_id=${userId}&emoji=${encodeURIComponent(emoji)}`
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Обновляем кнопку с новым эмодзи
                buttonElement.textContent = emoji;
            }
        })
        .catch(err => {
            // Ошибка сохранения эмодзи (тихо игнорируем)
        });
    }

    // Подключение стилей
    function loadStyles() {
        if (document.querySelector('link[href*="sales-progress-widget"]')) {
            return;
        }

        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.type = 'text/css';
        link.href = '/local/modules/sales.progress/assets/css/widget.css';
        document.head.appendChild(link);
    }

    // Функция проверки появления виджета
    function checkForWidget() {
        attempts++;

        if (attempts > CONFIG.MAX_ATTEMPTS) {
            return;
        }

        addSalesProgressWidget();

        if (!widgetAdded) {
            setTimeout(checkForWidget, CONFIG.CHECK_INTERVAL);
        }
    }

    // Наблюдатель за изменениями DOM
    function observeForPopups() {
        const observer = new MutationObserver(function(mutations) {
            let shouldCheck = false;

            mutations.forEach(function(mutation) {
                // Проверяем изменения атрибутов
                if (mutation.type === 'attributes' && mutation.target.id === 'bx-avatar-header-popup') {
                    const popup = mutation.target;
                    if (popup.style.display === 'block' && popup.classList.contains('--open')) {
                        shouldCheck = true;
                    } else if (popup.style.display === 'none' || !popup.classList.contains('--open')) {
                        // Меню закрылось - останавливаем обновление
                        stopAutoUpdate();
                        widgetAdded = false;
                        currentWidgetElement = null;
                    }
                }

                // Проверяем добавленные узлы
                mutation.addedNodes.forEach(function(node) {
                    if (node.nodeType === 1) {
                        if (node.id === 'bx-avatar-header-popup' ||
                            (node.matches && node.matches('.popup-window.intranet-avatar-widget-base-popup'))) {
                            shouldCheck = true;
                        }

                        if (node.querySelector && node.querySelector('#bx-avatar-header-popup')) {
                            shouldCheck = true;
                        }
                    }
                });
            });

            if (shouldCheck) {
                widgetAdded = false;
                attempts = 0;
                setTimeout(checkForWidget, 200);
            }
        });

        observer.observe(document.body, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['style', 'class']
        });

        return observer;
    }

    // Обработчик клика по аватару
    function onAvatarClick() {
        widgetAdded = false;
        attempts = 0;

        setTimeout(() => {
            checkForWidget();
        }, 300);
    }

    // Глобальная функция для принудительного обновления
    window.SalesProgressWidget = {
        refresh: function() {
            updateWidgetData();
        },
        clearCache: function() {
            localStorage.removeItem(CONFIG.CACHE_KEY);
        }
    };

    // Подписка на push-события для получения эмодзи
    function subscribeToPushEvents() {
        if (typeof BX !== 'undefined' && BX.PULL) {
            // Слушаем события из модуля sales.progress
            BX.addCustomEvent('onPullEvent-sales.progress', function(command, params) {
                if (command === 'show_emoji' && params && params.emoji) {
                    showFullscreenEmoji(params.emoji);
                }
            });

            // Подписываемся на события Pull через BX.PULL.subscribe (если доступно)
            if (typeof BX.PULL.subscribe === 'function') {
                BX.PULL.subscribe({
                    moduleId: 'sales.progress',
                    command: 'show_emoji',
                    callback: function(params) {
                        if (params && params.emoji) {
                            showFullscreenEmoji(params.emoji);
                        }
                    }
                });
            }
        } else {
            setTimeout(subscribeToPushEvents, 1000);
        }
    }

    // Инициализация
    function init() {
        // Подписываемся на push-события
        subscribeToPushEvents();

        // Запускаем наблюдатель
        observeForPopups();

        // Слушаем клики по аватару
        document.addEventListener('click', function(e) {
            const avatar = e.target.closest('.ui-icon-set--person') ||
                          e.target.closest('[data-id="avatar"]') ||
                          e.target.closest('[data-id="bx-avatar-widget"]') ||
                          e.target.closest('.air-user-profile') ||
                          e.target.closest('.intranet-header-user') ||
                          e.target.closest('.user-block') ||
                          e.target.closest('.intranet-header-block-user');

            if (avatar) {
                onAvatarClick();
            }
        });

        // Обновляем данные при изменении фокуса окна
        document.addEventListener('visibilitychange', function() {
            if (!document.hidden && currentWidgetElement) {
                updateWidgetData();
            }
        });

        // Глобальный обработчик для кнопок эмодзи через делегирование
        document.addEventListener('click', function(e) {
            // Проверяем клик по кнопке эмодзи
            const emojiButton = e.target.closest('.sales-progress-widget__emoji-button');
            if (emojiButton) {
                e.preventDefault();
                e.stopPropagation();

                const dropdown = emojiButton.nextElementSibling;
                if (!dropdown || !dropdown.classList.contains('sales-progress-widget__emoji-dropdown')) {
                    return;
                }

                const isOpen = dropdown.classList.contains('open');

                // Закрываем все другие открытые дропдауны
                document.querySelectorAll('.sales-progress-widget__emoji-dropdown.open').forEach(d => {
                    if (d !== dropdown) {
                        d.classList.remove('open');
                    }
                });

                // Переключаем текущий дропдаун
                if (isOpen) {
                    dropdown.classList.remove('open');
                } else {
                    dropdown.classList.add('open');
                }
                return;
            }

            // Проверяем клик по опции эмодзи
            const emojiOption = e.target.closest('.sales-progress-widget__emoji-option');
            if (emojiOption) {
                e.preventDefault();
                e.stopPropagation();

                const emoji = emojiOption.getAttribute('data-emoji');

                const emojiSelector = emojiOption.closest('.sales-progress-widget__emoji-selector');
                if (!emojiSelector) {
                    return;
                }

                const button = emojiSelector.querySelector('.sales-progress-widget__emoji-button');
                if (!button) {
                    return;
                }

                const userId = button.getAttribute('data-user-id');

                // НЕ показываем эмодзи отправителю - только сохраняем и отправляем получателю
                saveUserEmoji(userId, emoji, button);

                // Закрываем дропдаун
                const dropdown = emojiOption.closest('.sales-progress-widget__emoji-dropdown');
                if (dropdown) {
                    dropdown.classList.remove('open');
                }
                return;
            }

            // Закрываем дропдауны при клике вне их
            if (!e.target.closest('.sales-progress-widget__emoji-selector')) {
                const openDropdowns = document.querySelectorAll('.sales-progress-widget__emoji-dropdown.open');
                if (openDropdowns.length > 0) {
                    openDropdowns.forEach(d => {
                        d.classList.remove('open');
                    });
                }
            }
        }, true);
    }

    // Запуск
    init();
});