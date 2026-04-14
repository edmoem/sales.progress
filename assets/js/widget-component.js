(function() {
    'use strict';

    document.addEventListener('DOMContentLoaded', function() {
        const container = document.querySelector('.sales-progress-widget-container');
        if (!container) return;

        const ajaxUrl = container.dataset.ajaxUrl;
        const userId = container.dataset.userId;
        const refreshBtn = container.querySelector('.sales-progress-widget__refresh');

        // Функция обновления данных
        function updateWidget() {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', ajaxUrl, true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');

            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4 && xhr.status === 200) {
                    try {
                        const response = JSON.parse(xhr.responseText);
                        if (response.success) {
                            updateWidgetContent(response.data);
                        }
                    } catch (e) {
                        // Error parsing response - ignore in production
                    }
                }
            };

            xhr.send('action=get_widget_data&force_update=Y');
        }

        // Обновление содержимого виджета
        function updateWidgetContent(data) {
            // Обновляем личный план
            const personalValue = container.querySelector('.sales-progress-widget__progress-item:first-child .sales-progress-widget__progress-value');
            if (personalValue) {
                personalValue.textContent = formatNumber(data.personal.current) + ' / ' + formatNumber(data.personal.plan) + '₽';
            }

            const personalFill = container.querySelector('.sales-progress-widget__progress-fill.personal');
            if (personalFill) {
                personalFill.style.width = Math.min(100, data.personal.percent) + '%';
                personalFill.querySelector('span').textContent = data.personal.percent + '%';
            }

            // Обновляем план компании
            const companyValue = container.querySelector('.sales-progress-widget__progress-item:last-child .sales-progress-widget__progress-value');
            if (companyValue) {
                companyValue.textContent = formatNumber(data.company.current) + ' / ' + formatNumber(data.company.plan) + '₽';
            }

            const companyFill = container.querySelector('.sales-progress-widget__progress-fill.company');
            if (companyFill) {
                companyFill.style.width = Math.min(100, data.company.percent) + '%';
                companyFill.querySelector('span').textContent = data.company.percent + '%';
            }

            // Обновляем время
            const timeEl = container.querySelector('.sales-progress-widget__update-time');
            if (timeEl) {
                timeEl.textContent = 'Обновлено: ' + data.lastUpdate;
            }
        }

        // Форматирование чисел
        function formatNumber(num) {
            return Math.round(num).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
        }

        // Обработчик кнопки обновления
        if (refreshBtn) {
            refreshBtn.addEventListener('click', function() {
                this.style.animation = 'spin 1s linear';
                updateWidget();
                setTimeout(() => {
                    this.style.animation = '';
                }, 1000);
            });
        }

        // Автообновление каждые 30 секунд
        setInterval(updateWidget, 30000);
    });
})();