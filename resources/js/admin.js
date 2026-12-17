import { initPersianInputs } from './persian-inputs';

function initAutoSubmitSelects() {
    document.querySelectorAll('select[data-auto-submit]').forEach((select) => {
        if (select.dataset.autoSubmitBound === 'true') {
            return;
        }

        select.dataset.autoSubmitBound = 'true';
        select.addEventListener('change', () => select.form?.requestSubmit());
    });
}

// ═══════════════════════════════════════════════
// جستجوی حرفه‌ای منوی ادمین
// ═══════════════════════════════════════════════

/**
 * نرمالایز متن فارسی برای جستجو:
 * ي←ی ، ك←ک ، حذف نیم‌فاصله/ZWJ ، یکدست‌سازی فاصله‌ها
 */
function normalizeNavSearchText(value) {
    return (value || '')
        .toString()
        .toLowerCase()
        .replace(/ي/g, 'ی')
        .replace(/ك/g, 'ک')
        .replace(/‌|‍/g, '')
        .replace(/\s+/g, ' ')
        .trim();
}

function initNavSearch() {
    const input = document.getElementById('admin-nav-search');
    const nav = document.getElementById('admin-nav');
    if (!input || !nav || input.dataset.navSearchBound === 'true') {
        return;
    }
    input.dataset.navSearchBound = 'true';

    // ساختار: گروه‌ها + آیتم‌های هر گروه
    const structure = [];
    let current = null;

    Array.from(nav.children).forEach((el) => {
        if (el.matches && el.matches('.admin-nav-group-label')) {
            current = { label: el, items: [] };
            structure.push(current);
        } else if (el.tagName === 'A') {
            if (!current) {
                current = { label: null, items: [] };
                structure.push(current);
            }
            el.dataset.navSearchOrig = el.innerHTML;
            current.items.push(el);
        }
    });

    if (structure.length === 0) {
        return;
    }

    // استایل هایلایت
    const styleId = 'nav-search-style';
    if (!document.getElementById(styleId)) {
        const style = document.createElement('style');
        style.id = styleId;
        style.textContent = `
            .admin-nav a mark.nav-search-mark {
                background: rgba(251, 191, 36, 0.35);
                color: inherit;
                border-radius: 3px;
                padding: 0 1px;
            }
            .admin-nav-empty {
                padding: 1rem;
                text-align: center;
                color: #a1a1aa;
                font-size: 12px;
            }
        `;
        document.head.appendChild(style);
    }

    // حالت «نتیجه‌ای یافت نشد»
    let emptyState = nav.querySelector('.admin-nav-empty');
    if (!emptyState) {
        emptyState = document.createElement('p');
        emptyState.className = 'admin-nav-empty';
        emptyState.style.display = 'none';
        emptyState.textContent = 'موردی با این جستجو یافت نشد';
        nav.appendChild(emptyState);
    }

    const highlight = (element, term) => {
        const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
        const nodes = [];
        while (walker.nextNode()) {
            nodes.push(walker.currentNode);
        }

        nodes.forEach((node) => {
            const normalized = normalizeNavSearchText(node.nodeValue);
            const original = node.nodeValue;
            if (!normalized.includes(term)) {
                return;
            }

            const fragment = document.createDocumentFragment();
            let originalIndex = 0;
            let normalizedIndex = 0;
            const lowerOriginal = original.toLowerCase();
            const lowerMap = [];
            for (let i = 0; i < original.length; i++) {
                lowerMap.push(lowerOriginal[i]);
            }

            // پیمایش ساده و مطمئن: تقسیم بر اساس نرمالایز‌شده
            const parts = [];
            let cursor = 0;
            let normCursor = 0;
            const normalizedOriginal = normalizeNavSearchText(original);

            while (normCursor < normalizedOriginal.length) {
                const idx = normalizedOriginal.indexOf(term, normCursor);
                if (idx === -1) {
                    parts.push({ text: original.slice(cursor), match: false });
                    break;
                }
                // نگاشت rough از normalized index به original index (ی/ک/نیم‌فاصله طول را تغییر می‌دهد)
                let origIdx = cursor;
                let count = 0;
                while (origIdx < original.length && count < idx) {
                    const ch = original[origIdx];
                    if (ch !== '‌' && ch !== '‍' && ch !== ' ' || /\S/.test(ch)) {
                        count++;
                    }
                    origIdx++;
                }
                parts.push({ text: original.slice(cursor, origIdx), match: false });
                let matchEnd = origIdx;
                let matchCount = 0;
                while (matchEnd < original.length && matchCount < term.length) {
                    const ch = original[matchEnd];
                    if (ch !== '‌' && ch !== '‍' && ch !== ' ') {
                        matchCount++;
                    }
                    matchEnd++;
                }
                parts.push({ text: original.slice(origIdx, matchEnd), match: true });
                cursor = matchEnd;
                normCursor = idx + term.length;
            }

            parts.forEach((part) => {
                if (part.text === '') {
                    return;
                }
                if (part.match) {
                    const mark = document.createElement('mark');
                    mark.className = 'nav-search-mark';
                    mark.textContent = part.text;
                    fragment.appendChild(mark);
                } else {
                    fragment.appendChild(document.createTextNode(part.text));
                }
            });

            node.parentNode.replaceChild(fragment, node);
        });
    };

    const applyFilter = () => {
        const term = normalizeNavSearchText(input.value);
        let anyVisible = false;

        structure.forEach(({ label, items }) => {
            const labelMatch = term !== '' && label && normalizeNavSearchText(label.textContent).includes(term);
            let groupAnyVisible = false;

            items.forEach((item) => {
                item.innerHTML = item.dataset.navSearchOrig; // بازگردانی قبل از هر محاسبه
                const match = term === '' || labelMatch || normalizeNavSearchText(item.textContent).includes(term);
                item.style.display = match ? '' : 'none';
                if (match) {
                    groupAnyVisible = true;
                    if (term !== '' && !labelMatch) {
                        highlight(item, term);
                    }
                }
            });

            if (label) {
                label.style.display = (term === '' || groupAnyVisible) ? '' : 'none';
            }
            if (term === '' || groupAnyVisible) {
                anyVisible = true;
            }
        });

        emptyState.style.display = (term !== '' && !anyVisible) ? '' : 'none';
    };

    input.addEventListener('input', applyFilter);

    // Enter → رفتن به اولین نتیجه | Esc → پاک کردن
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            input.value = '';
            applyFilter();
        } else if (event.key === 'Enter') {
            const firstVisible = structure
                .flatMap((g) => g.items)
                .find((item) => item.style.display !== 'none');
            if (firstVisible) {
                window.location.href = firstVisible.href;
            }
            event.preventDefault();
        }
    });

    applyFilter();
}

async function initAdminPanel() {
    try {
        await initPersianInputs();
    } catch (error) {
        console.error('Failed to initialize admin Persian inputs:', error);
    }

    initAutoSubmitSelects();
    initNavSearch();
        initSidebarScrollRestore();
}
// ═══════════════════════════════════════════════
// حفظ موقعیت اسکرول منوی ادمین بعد از رفرش
// ═══════════════════════════════════════════════
function initSidebarScrollRestore() {
    const nav = document.getElementById('admin-nav');
    if (!nav || nav.dataset.scrollRestoreBound === 'true') {
        return;
    }
    nav.dataset.scrollRestoreBound = 'true';

    // آیتم فعال را پیدا کن (aria-current / کلاس active / هر کلاسی که 'active' دارد)
    const active = nav.querySelector('a[aria-current="page"]')
        || nav.querySelector('a.active')
        || nav.querySelector('a[class*="active"]');

    if (active) {
        const navRect = nav.getBoundingClientRect();
        const activeRect = active.getBoundingClientRect();
        const topOffset = 90; // فاصله‌ی آیتم فعال از بالای منو (فضای تنفس)
        nav.scrollTop += (activeRect.top - navRect.top) - topOffset;
        return;
    }

    // اگه آیتم فعالی پیدا نشد، آخرین موقعیت ذخیره‌شده را برگردون
    const saved = sessionStorage.getItem('admin-nav-scroll');
    if (saved !== null) {
        nav.scrollTop = parseInt(saved, 10) || 0;
    }

    // قبل از رفتن به صفحه‌ی جدید، موقعیت اسکرول را ذخیره کن
    nav.addEventListener('click', (event) => {
        if (event.target.closest('a')) {
            sessionStorage.setItem('admin-nav-scroll', String(nav.scrollTop));
        }
    });
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAdminPanel);
} else {
    initAdminPanel();
}
