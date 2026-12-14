// Base path is injected by index.php from config.php (window.WIKI_BASE).
// Fallback: empty string (site at domain root). Change only config.php.
const BASE = (typeof window !== 'undefined' && window.WIKI_BASE != null)
    ? String(window.WIKI_BASE).replace(/\/+$/, '')
    : '';

function url(path) {
    if (!path || path === '/') return BASE || '/';
    return BASE + (path.startsWith('/') ? path : '/' + path);
}

function api(path) {
    return url('/api/' + path.replace(/^\//, ''));
}

function wikiSections(markdown) {
    const lines = String(markdown).split('\n');
    let inFrontMatter = lines[0] && lines[0].trim() === '---';
    let fence = null;
    const sections = [];

    for (let i = 0; i < lines.length; i++) {
        const line = lines[i];
        if (inFrontMatter) {
            if (i > 0 && line.trim() === '---') inFrontMatter = false;
            continue;
        }

        const fenceMatch = line.match(/^(`{3,}|~{3,})/);
        if (fenceMatch) {
            const marker = fenceMatch[1][0];
            if (!fence) fence = marker;
            else if (line.startsWith(fence)) fence = null;
            continue;
        }
        if (fence) continue;

        const heading = /^(#{1,6})\s+(.+?)\s*#*\s*$/.exec(line);
        if (heading) sections.push({ start: i, title: heading[2].trim() });
    }

    sections.forEach((section, index) => {
        section.end = index + 1 < sections.length ? sections[index + 1].start : lines.length;
    });

    return { lines, sections };
}

function openExternalLinks(root) {
    if (!root) return;
    root.querySelectorAll('a[href]').forEach(a => {
        let parsed;
        try {
            parsed = new URL(a.getAttribute('href'), window.location.href);
        } catch (e) {
            return;
        }
        if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') return;
        if (parsed.origin === window.location.origin) return;
        a.target = '_blank';
        a.rel = 'noopener noreferrer';
    });
}

function addCopyButtons(root) {
    if (!root) return;
    root.querySelectorAll('pre').forEach(pre => {
        const code = pre.querySelector('code');
        if (!code || pre.closest('.code-block')) return;

        const wrap = document.createElement('div');
        wrap.className = 'code-block';
        pre.parentNode.insertBefore(wrap, pre);
        wrap.appendChild(pre);

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'code-copy';
        button.textContent = 'Copy';
        button.addEventListener('click', async () => {
            const text = code.textContent.replace(/\n$/, '');
            try {
                await navigator.clipboard.writeText(text);
                button.textContent = 'Copied';
            } catch (e) {
                button.textContent = 'Copy failed';
            }
            window.setTimeout(() => {
                button.textContent = 'Copy';
            }, 1500);
        });
        wrap.appendChild(button);
    });
}

const Wiki = {
    content: null,
    loggedIn: false,
    canEdit: true,
    currentPage: null,

    init() {
        this.content = document.getElementById('content');
    },

    async checkAuth() {
        try {
            const response = await fetch(api('me.php'), { credentials: 'same-origin' });
            const data = await response.json();
            this.loggedIn = !!data.logged_in;
            this.canEdit = data.can_edit !== false;
        } catch (e) {
            this.loggedIn = false;
            this.canEdit = false;
        }
        this.renderAuthArea();
    },

    renderAuthArea() {
        const area = document.getElementById('auth-area');
        if (!area) return;

        if (this.loggedIn) {
            area.innerHTML =
                '<span class="auth-status">Signed in</span>' +
                '<a class="btn btn-primary btn-sm" href="' + url('/admin/new.php') + '">New page</a>' +
                '<button type="button" id="logout-btn" class="btn btn-ghost btn-sm">Logout</button>';
            const btn = document.getElementById('logout-btn');
            if (btn) {
                btn.addEventListener('click', () => this.logout());
            }
        } else if (this.canEdit) {
            const redirect = encodeURIComponent(window.location.pathname + window.location.search);
            area.innerHTML =
                '<a class="btn btn-ghost btn-sm" href="' + url('/admin/login.php') +
                '?redirect=' + redirect + '">Login</a>';
        } else {
            area.innerHTML = '';
        }
    },

    async logout() {
        try {
            await fetch(api('logout.php'), {
                method: 'POST',
                credentials: 'same-origin'
            });
        } catch (e) { /* ignore */ }
        this.loggedIn = false;
        this.renderAuthArea();
        // Re-render current page so Edit button disappears
        if (this.currentPage) {
            this.loadPage(this.currentPage);
        }
    },

    addEditBar(page) {
        if (!this.loggedIn || !this.canEdit || !page) return;

        const bar = document.createElement('div');
        bar.className = 'page-actions';

        const editLink = document.createElement('a');
        editLink.className = 'btn btn-primary btn-sm';
        editLink.href = url('/admin/edit.php?file=' + encodeURIComponent(page));
        editLink.textContent = 'Edit';
        bar.appendChild(editLink);

        const deleteBtn = document.createElement('button');
        deleteBtn.type = 'button';
        deleteBtn.className = 'btn btn-danger btn-sm';
        deleteBtn.textContent = 'Delete';
        deleteBtn.addEventListener('click', () => this.deletePage(page));
        bar.appendChild(deleteBtn);

        this.content.insertBefore(bar, this.content.firstChild);
    },

    addSectionEdits(markdown, page) {
        if (!this.loggedIn || !this.canEdit || !page) return;

        const sections = wikiSections(markdown).sections;
        const headings = this.content.querySelectorAll('h1, h2, h3, h4, h5, h6');
        headings.forEach((heading, index) => {
            if (!sections[index]) return;
            const link = document.createElement('a');
            link.className = 'section-edit';
            link.href = url('/admin/edit.php?file=' + encodeURIComponent(page) + '&section=' + index);
            link.textContent = 'Edit';
            link.title = 'Edit this section';
            heading.appendChild(link);
        });
    },

    async deletePage(page) {
        const name = page + '.md';
        if (!window.confirm('Delete ' + name + '? This cannot be undone.')) return;

        try {
            const response = await fetch(api('delete.php'), {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                credentials: 'same-origin',
                body: JSON.stringify({ page: page })
            });
            const data = await response.json();
            if (!data.success) {
                window.alert(data.error || 'Could not delete page');
                return;
            }
            this.navigateToPage('home');
        } catch (e) {
            window.alert('Could not delete page');
        }
    },

    async loadNav() {
        const nav = document.getElementById('main-nav');
        if (!nav) return;

        try {
            const response = await fetch(api('navigation.php?top=1'));
            if (!response.ok) return;
            const pages = await response.json();

            // Build links for top-level pages, then keep Categories at the end
            const frag = document.createDocumentFragment();
            pages.forEach(p => {
                const a = document.createElement('a');
                a.href = url('/' + p.page.split('/').map(encodeURIComponent).join('/'));
                a.dataset.page = p.page;
                a.textContent = p.title;
                a.addEventListener('click', event => {
                    event.preventDefault();
                    this.navigateToPage(p.page);
                });
                frag.appendChild(a);
            });

            // Categories link (already in the HTML, or re-add if we cleared)
            let cat = nav.querySelector('[data-special="categories"]');
            if (!cat) {
                cat = document.createElement('a');
                cat.href = url('/categories');
                cat.dataset.special = 'categories';
                cat.textContent = 'Categories';
                cat.addEventListener('click', event => {
                    event.preventDefault();
                    this.loadCategories();
                });
            }

            nav.innerHTML = '';
            nav.appendChild(frag);
            nav.appendChild(cat);
        } catch (e) {
            // Leave the static Categories link if the request fails
        }
    },

    async loadPage(page) {
        window.scrollTo(0, 0);
        this.currentPage = page;

        if (this.currentToc && this.currentToc.parentNode) {
            this.currentToc.parentNode.removeChild(this.currentToc);
            this.currentToc = null;
        }
        if (this.content) this.content.classList.remove('has-toc');

        try {
            const response = await fetch(api('page.php?page=' + encodeURIComponent(page)));
            if (!response.ok) throw new Error('Page not found');

            const data = await response.json();
            if (!data.success) throw new Error(data.error || 'Unable to load page');

            const markdown = this.removeFrontMatter(data.markdown);
            this.content.innerHTML = marked.parse(markdown);
            this.setTitle(this.pageHeading() || page);
            openExternalLinks(this.content);
            addCopyButtons(this.content);
            this.addEditBar(page);
            this.addPageCategories(data.markdown);
            this.addTableOfContents();
            this.addSectionEdits(data.markdown, page);
            this.makeTablesSortable();
            this.addLastModified(data.modified);
            this.placeTopCategories();
        } catch (error) {
            this.content.innerHTML = '<h1>Page not found</h1><p>' +
                this.escapeHtml(error.message) + '</p>';
            this.setTitle('Page not found');
            // Offer to create the page when logged in and the path is valid
            if (this.loggedIn && this.canEdit && page && /^[A-Za-z0-9/_-]+$/.test(page)) {
                const bar = document.createElement('div');
                bar.className = 'page-actions';
                const createLink = document.createElement('a');
                createLink.className = 'btn btn-primary btn-sm';
                createLink.href = url('/admin/edit.php?file=' + encodeURIComponent(page));
                createLink.textContent = 'Create this page';
                bar.appendChild(createLink);
                this.content.insertBefore(bar, this.content.firstChild);
            }
        }
    },

    wikiName() {
        const brand = document.querySelector('header h1');
        return (brand && brand.textContent.trim()) || 'Markdown Wiki';
    },

    pageHeading() {
        const heading = this.content && this.content.querySelector('h1');
        if (!heading) return '';
        const clone = heading.cloneNode(true);
        clone.querySelectorAll('.section-edit').forEach(node => node.remove());
        return clone.textContent.trim();
    },

    setTitle(pageTitle) {
        const wiki = this.wikiName();
        const page = String(pageTitle || '').trim();
        document.title = page && page.toLowerCase() !== wiki.toLowerCase()
            ? wiki + ' - ' + page
            : wiki;
    },

    addLastModified(timestamp) {
        const when = new Date(Number(timestamp) * 1000);
        if (!timestamp || Number.isNaN(when.getTime())) return;

        const note = document.createElement('p');
        note.className = 'last-modified';
        note.textContent = 'Last modified ' + when.toLocaleString(undefined, {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });

        const body = this.content.querySelector('.page-body') || this.content;
        body.appendChild(note);
    },

    makeTablesSortable() {
        this.content.querySelectorAll('table').forEach(table => {
            const head = table.querySelector('thead');
            const body = table.querySelector('tbody');
            if (!head || !body || !head.rows.length) return;

            const headers = [...head.rows[0].cells];
            let sortFirst = null;

            headers.forEach((th, index) => {
                th.tabIndex = 0;
                th.classList.add('sortable');
                th.title = 'Sort by this column';
                th.setAttribute('aria-sort', 'none');

                const sort = () => {
                    const ascending = th.getAttribute('aria-sort') !== 'ascending';
                    headers.forEach(other => other.setAttribute('aria-sort', 'none'));
                    th.setAttribute('aria-sort', ascending ? 'ascending' : 'descending');

                    const rows = [...body.rows];
                    const numeric = rows.every(row => {
                        const value = (row.cells[index]?.textContent || '').trim();
                        return value === '' || !isNaN(value.replace(/,/g, ''));
                    });

                    rows.sort((a, b) => {
                        const av = (a.cells[index]?.textContent || '').trim();
                        const bv = (b.cells[index]?.textContent || '').trim();
                        const result = numeric
                            ? (parseFloat(av.replace(/,/g, '')) || 0) - (parseFloat(bv.replace(/,/g, '')) || 0)
                            : av.localeCompare(bv, undefined, { numeric: true, sensitivity: 'base' });
                        return ascending ? result : -result;
                    });

                    rows.forEach(row => body.appendChild(row));
                };

                if (index === 0) sortFirst = sort;

                th.addEventListener('click', sort);
                th.addEventListener('keydown', event => {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        sort();
                    }
                });
            });

            if (sortFirst) sortFirst();
        });
    },

    removeFrontMatter(markdown) {
        return markdown.replace(/^---\s*\n[\s\S]*?\n---\s*\n?/, '');
    },

    addPageCategories(markdown) {
        const categories = this.parseCategories(markdown);
        if (!categories.length) return;

        const top = this.categoryBox(categories, true);
        const h1 = this.content.querySelector('h1');
        if (h1) {
            h1.insertAdjacentElement('afterend', top);
        } else {
            const actions = this.content.querySelector('.page-actions');
            if (actions) actions.insertAdjacentElement('afterend', top);
            else this.content.insertBefore(top, this.content.firstChild);
        }

        this.content.appendChild(this.categoryBox(categories));
    },

    placeTopCategories() {
        const top = this.content.querySelector('.page-categories-top');
        if (!top) return;

        const update = () => {
            top.classList.remove('is-shown');
            const tallerThanScreen = this.content.offsetHeight > window.innerHeight;
            top.classList.toggle('is-shown', tallerThanScreen);
        };

        update();
        this.content.querySelectorAll('img').forEach(img => {
            if (!img.complete) img.addEventListener('load', update, { once: true });
        });
    },

    categoryBox(categories, atTop) {
        const box = document.createElement('div');
        box.className = 'page-categories' + (atTop ? ' page-categories-top' : '');

        const label = document.createElement('strong');
        label.textContent = 'Categories: ';
        box.appendChild(label);

        categories.forEach((category, index) => {
            if (index) box.appendChild(document.createTextNode(' '));

            const link = document.createElement('a');
            link.href = url('/categories/' + this.categoryUrl(category));
            link.textContent = category.split('/').join(' / ');
            link.addEventListener('click', event => {
                event.preventDefault();
                this.loadCategory(category);
            });
            box.appendChild(link);
        });

        return box;
    },

    parseCategories(markdown) {
        const match = markdown.match(/^---\s*\n([\s\S]*?)\n---\s*(?:\n|$)/);
        if (!match) return [];

        const lines = match[1].split(/\r?\n/);
        const categories = [];
        let inCategories = false;

        for (const line of lines) {
            if (/^categories:\s*$/.test(line.trim())) {
                inCategories = true;
                this._categoryStack = [];
                continue;
            }

            if (inCategories) {
                const item = line.match(/^(\s*)-\s*(.+?)\s*$/);
                if (item) {
                    const indent = item[1].replace(/\t/g, '  ').length;
                    let name = item[2].trim().replace(/^["']|["']$/g, '');
                    if (!name || name.includes('..')) continue;

                    let path;
                    if (name.includes('/')) {
                        path = name.split('/').map(part => part.trim()).filter(Boolean).join('/');
                        this._categoryStack = [{indent, path}];
                    } else {
                        this._categoryStack = (this._categoryStack || []).filter(entry => entry.indent < indent);
                        const parent = this._categoryStack.length
                            ? this._categoryStack[this._categoryStack.length - 1].path
                            : '';
                        path = parent ? parent + '/' + name : name;
                        this._categoryStack.push({indent, path});
                    }
                    categories.push(path);
                } else if (line.trim() !== '') {
                    break;
                }
            }
        }

        this._categoryStack = [];
        return [...new Set(categories)];
    },

    categoryUrl(category) {
        return String(category).split('/').map(encodeURIComponent).join('/');
    },

    listSize() {
        const allowed = [10, 20, 50, 100];
        let raw = '20';
        try {
            raw = localStorage.getItem('wiki-list-size') || '20';
        } catch (e) { /* ignore */ }
        if (raw === 'all') return Infinity;
        const size = parseInt(raw, 10);
        return allowed.includes(size) ? size : 20;
    },

    setListSize(value) {
        const raw = value === 'all' ? 'all' : String(parseInt(value, 10) || 20);
        try {
            localStorage.setItem('wiki-list-size', raw);
        } catch (e) { /* ignore */ }
    },

    slicePage(items, page) {
        const size = this.listSize();
        const total = items.length;
        const pages = size === Infinity ? 1 : Math.max(1, Math.ceil(total / size) || 1);
        const current = Math.min(Math.max(1, page || 1), pages);
        const start = size === Infinity ? 0 : (current - 1) * size;
        const slice = size === Infinity ? items.slice() : items.slice(start, start + size);
        return { slice, current, pages, total, size, start };
    },

    pagerHtml(info) {
        if (!info.total) return '';
        const from = info.start + 1;
        const end = info.start + info.slice.length;
        const sizes = [10, 20, 50, 100];
        const options = sizes.map(n =>
            '<option value="' + n + '"' + (n === info.size ? ' selected' : '') + '>' + n + '</option>'
        ).join('') + '<option value="all"' + (info.size === Infinity ? ' selected' : '') + '>All</option>';
        const nav = info.pages > 1
            ? '<button type="button" class="btn btn-ghost btn-sm" data-page-dir="prev"' +
                (info.current <= 1 ? ' disabled' : '') + '>Previous</button>' +
              '<button type="button" class="btn btn-ghost btn-sm" data-page-dir="next"' +
                (info.current >= info.pages ? ' disabled' : '') + '>Next</button>'
            : '';
        return '<div class="list-pager" data-pager="' + info.key + '">' +
            '<label>Show <select data-page-size>' + options + '</select></label>' +
            '<span class="list-pager-status">' + from + '–' + end + ' of ' + info.total + '</span>' +
            nav + '</div>';
    },

    bindPagers(handler) {
        this.content.querySelectorAll('[data-pager]').forEach(pager => {
            const key = pager.dataset.pager;
            const select = pager.querySelector('[data-page-size]');
            if (select) {
                select.addEventListener('change', () => {
                    this.setListSize(select.value);
                    handler(key, 'size');
                });
            }
            pager.querySelectorAll('[data-page-dir]').forEach(btn => {
                btn.addEventListener('click', () => {
                    if (btn.disabled) return;
                    handler(key, btn.dataset.pageDir);
                });
            });
        });
    },

    renderCategoryItems(categories) {
        let html = '<ul class="category-list">';
        categories.forEach(category => {
            const path = category.path || category.name;
            html += '<li><a href="' + url('/categories/' + this.categoryUrl(path)) +
                '" data-category="' + this.escapeAttribute(path) +
                '">' + this.escapeHtml(category.name) +
                '</a> <span class="category-count">(' + category.count + ')</span>';
            if (category.children && category.children.length) {
                html += this.renderCategoryItems(category.children);
            }
            html += '</li>';
        });
        html += '</ul>';
        return html;
    },

    async loadCategories(pushState = true) {
        window.scrollTo(0, 0);
        this.currentPage = null;

        if (this.currentToc && this.currentToc.parentNode) {
            this.currentToc.parentNode.removeChild(this.currentToc);
            this.currentToc = null;
        }
        if (this.content) this.content.classList.remove('has-toc');

        try {
            const response = await fetch(api('categories.php'));
            const categories = await response.json();
            this._categoryList = Array.isArray(categories) ? categories : [];
            this._categoryPage = 1;
            this.renderCategories();

            if (pushState) history.pushState({type: 'categories'}, '', url('/categories'));
        } catch (error) {
            this.content.innerHTML = '<h1>Categories</h1><p>Unable to load categories.</p>';
            this.setTitle('Categories');
        }
    },

    renderCategories() {
        const info = this.slicePage(this._categoryList || [], this._categoryPage);
        this._categoryPage = info.current;

        let html = '<h1>Categories</h1>';
        this.setTitle('Categories');
        if (!info.total) {
            html += '<p>No categories have been created yet.</p>';
        } else {
            html += this.pagerHtml(Object.assign({ key: 'categories' }, info));
            html += this.renderCategoryItems(info.slice);
            html += this.pagerHtml(Object.assign({ key: 'categories' }, info));
        }

        this.content.innerHTML = html;
        this.content.querySelectorAll('[data-category]').forEach(link => {
            link.addEventListener('click', event => {
                event.preventDefault();
                this.loadCategory(link.dataset.category);
            });
        });
        this.bindPagers((key, action) => {
            if (action === 'size') this._categoryPage = 1;
            else if (action === 'next') this._categoryPage += 1;
            else this._categoryPage -= 1;
            this.renderCategories();
            window.scrollTo(0, 0);
        });
    },

    async loadCategory(category, pushState = true) {
        window.scrollTo(0, 0);
        this.currentPage = null;

        if (this.currentToc && this.currentToc.parentNode) {
            this.currentToc.parentNode.removeChild(this.currentToc);
            this.currentToc = null;
        }
        if (this.content) this.content.classList.remove('has-toc');

        try {
            const response = await fetch(api('category.php?category=' + encodeURIComponent(category)));
            if (!response.ok) throw new Error('Category not found');

            const data = await response.json();
            this._categoryData = data;
            this._subPage = 1;
            this._pagesPage = 1;
            this.renderCategory();

            if (pushState) {
                history.pushState(
                    {type: 'category', category},
                    '',
                    url('/categories/' + this.categoryUrl(category))
                );
            }
        } catch (error) {
            this.content.innerHTML = '<h1>Category not found</h1>';
            this.setTitle('Category not found');
        }
    },

    renderCategory() {
        const data = this._categoryData;
        if (!data) return;

        const subs = data.subcategories || [];
        const pages = data.pages || [];
        const subInfo = this.slicePage(subs, this._subPage);
        const pageInfo = this.slicePage(pages, this._pagesPage);
        this._subPage = subInfo.current;
        this._pagesPage = pageInfo.current;

        const crumbs = data.category.split('/');
        this.setTitle('Category: ' + crumbs.join(' / '));
        let html = '<h1>Category: ';
        crumbs.forEach((part, index) => {
            const path = crumbs.slice(0, index + 1).join('/');
            if (index) html += ' / ';
            if (index === crumbs.length - 1) {
                html += this.escapeHtml(part);
            } else {
                html += '<a href="' + url('/categories/' + this.categoryUrl(path)) +
                    '" data-category="' + this.escapeAttribute(path) + '">' +
                    this.escapeHtml(part) + '</a>';
            }
        });
        html += '</h1>';

        if (subInfo.total) {
            html += '<h2>Subcategories</h2>';
            html += this.pagerHtml(Object.assign({ key: 'subs' }, subInfo));
            html += '<ul class="category-list">';
            subInfo.slice.forEach(sub => {
                html += '<li><a href="' + url('/categories/' + this.categoryUrl(sub.path)) +
                    '" data-category="' + this.escapeAttribute(sub.path) + '">' +
                    this.escapeHtml(sub.name) +
                    '</a> <span class="category-count">(' + sub.count + ')</span></li>';
            });
            html += '</ul>';
            html += this.pagerHtml(Object.assign({ key: 'subs' }, subInfo));
        }

        html += '<p>' + pageInfo.total + ' page' +
            (pageInfo.total === 1 ? '' : 's') + ' in this category.</p>';

        if (!pageInfo.total) {
            html += '<p>No pages are associated with this category.</p>';
        } else {
            html += this.pagerHtml(Object.assign({ key: 'pages' }, pageInfo));
            html += '<ul class="page-list">';
            pageInfo.slice.forEach(page => {
                html += '<li><a href="' + url('/' + page.page.split('/').map(encodeURIComponent).join('/')) +
                    '" data-page="' + this.escapeAttribute(page.page) +
                    '">' + this.escapeHtml(page.title) + '</a></li>';
            });
            html += '</ul>';
            html += this.pagerHtml(Object.assign({ key: 'pages' }, pageInfo));
        }

        html += '<p class="back-link"><a href="' + url('/categories') +
            '" data-special="categories">← All categories</a></p>';

        this.content.innerHTML = html;

        this.content.querySelectorAll('[data-category]').forEach(link => {
            link.addEventListener('click', event => {
                event.preventDefault();
                this.loadCategory(link.dataset.category);
            });
        });

        this.content.querySelectorAll('[data-page]').forEach(link => {
            link.addEventListener('click', event => {
                event.preventDefault();
                this.navigateToPage(link.dataset.page);
            });
        });

        this.content.querySelectorAll('[data-special="categories"]').forEach(link => {
            link.addEventListener('click', event => {
                event.preventDefault();
                this.loadCategories();
            });
        });

        this.bindPagers((key, action) => {
            if (action === 'size') {
                this._subPage = 1;
                this._pagesPage = 1;
            } else if (key === 'subs') {
                this._subPage += action === 'next' ? 1 : -1;
            } else {
                this._pagesPage += action === 'next' ? 1 : -1;
            }
            this.renderCategory();
            window.scrollTo(0, 0);
        });
    },

    navigateToPage(page, pushState = true) {
        if (pushState) {
            history.pushState(
                {type: 'page', page},
                '',
                url('/' + page.split('/').map(encodeURIComponent).join('/'))
            );
        }
        this.loadPage(page);
    },

    async search(query, pushState = true) {
        if (!query.trim()) return;
        window.scrollTo(0, 0);
        this.currentPage = null;

        if (this.currentToc && this.currentToc.parentNode) {
            this.currentToc.parentNode.removeChild(this.currentToc);
            this.currentToc = null;
        }
        if (this.content) this.content.classList.remove('has-toc');

        try {
            const response = await fetch(api('search.php?q=' + encodeURIComponent(query)));
            const results = await response.json();

            let html = '<h1>Search results</h1><p>Results for: <strong>' +
                this.escapeHtml(query) + '</strong></p>';
            this.setTitle('Search results');

            if (!results.length) {
                html += '<p>No pages found.</p>';
            } else {
                html += '<ul class="page-list">';
                results.forEach(result => {
                    html += '<li class="search-hit"><a href="' + url('/' + result.page.split('/').map(encodeURIComponent).join('/')) +
                        '" data-page="' + this.escapeAttribute(result.page) +
                        '">' + this.escapeHtml(result.title) + '</a>' +
                        '<div class="search-file">' + this.escapeHtml(result.file || (result.page + '.md')) + '</div>' +
                        '<pre class="search-snippet">' + this.highlightMatch(result.snippet || '', query) + '</pre></li>';
                });
                html += '</ul>';
            }

            this.content.innerHTML = html;
            this.content.querySelectorAll('[data-page]').forEach(link => {
                link.addEventListener('click', event => {
                    event.preventDefault();
                    this.navigateToPage(link.dataset.page);
                });
            });

            if (pushState) {
                history.pushState(
                    {type: 'search', query},
                    '',
                    url('/search?q=' + encodeURIComponent(query))
                );
            }
        } catch (error) {
            this.content.innerHTML = '<p>Search failed.</p>';
            this.setTitle('Search');
        }
    },

    escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = value;
        return div.innerHTML;
    },

    highlightMatch(text, query) {
        const escaped = this.escapeHtml(text);
        const safe = this.escapeHtml(query).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        if (!safe) return escaped;
        return escaped.replace(new RegExp(safe, 'gi'), match => '<mark>' + match + '</mark>');
    },

    escapeAttribute(value) {
        return this.escapeHtml(value).replace(/"/g, '&quot;');
    },

    currentPath() {
        let path = window.location.pathname || '/';
        if (BASE && path.startsWith(BASE)) {
            path = path.slice(BASE.length) || '/';
        }
        return path.replace(/^\/+|\/+$/g, '');
    },

    handleCurrentUrl() {
        const path = this.currentPath();

        if (path === 'categories') {
            this.loadCategories(false);
            return;
        }

        if (path.startsWith('categories/')) {
            this.loadCategory(
                decodeURIComponent(path.substring('categories/'.length)),
                false
            );
            return;
        }

        if (path === 'search') {
            const query = new URLSearchParams(window.location.search).get('q') || '';
            this.search(query, false);
            return;
        }

        this.loadPage(path || 'home');
    },

    addTableOfContents() {
        const headings = this.content.querySelectorAll('h2, h3, h4');
        const sections = this.content.querySelectorAll('h2');

        if (sections.length < 3) {
            return;
        }

        const toc = document.createElement('aside');
        toc.className = 'table-of-contents';

        const title = document.createElement('div');
        title.className = 'toc-title';
        title.textContent = 'Contents';

        const list = document.createElement('ul');

        headings.forEach((heading, index) => {
            let id = heading.textContent
                .toLowerCase()
                .trim()
                .replace(/[^\w\s-]/g, '')
                .replace(/\s+/g, '-');

            if (!id) {
                id = 'section-' + (index + 1);
            }

            let originalId = id;
            let counter = 2;

            while (document.getElementById(id)) {
                id = originalId + '-' + counter;
                counter++;
            }

            heading.id = id;

            const item = document.createElement('li');

            if (heading.tagName === 'H3') {
                item.className = 'toc-h3';
            } else if (heading.tagName === 'H4') {
                item.className = 'toc-h4';
            }

            const link = document.createElement('a');
            link.href = '#' + id;
            link.textContent = heading.textContent;

            link.addEventListener('click', event => {
                event.preventDefault();
                heading.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
                history.replaceState(null, '', '#' + id);
            });

            item.appendChild(link);
            list.appendChild(item);
        });

        toc.appendChild(title);
        toc.appendChild(list);

        // Keep the heading full width. The article and the contents sit in
        // separate columns so the contents cannot cover the text.
        const h1 = this.content.querySelector('h1');
        const actions = this.content.querySelector('.page-actions');
        const body = document.createElement('div');
        body.className = 'page-body';

        [...this.content.childNodes].forEach(node => {
            if (node === h1 || node === actions) return;
            if (node.classList && node.classList.contains('page-categories-top')) return;
            body.appendChild(node);
        });

        const columns = document.createElement('div');
        columns.className = 'page-columns';
        columns.appendChild(body);
        columns.appendChild(toc);

        this.content.appendChild(columns);
        this.content.classList.add('has-toc');
        this.currentToc = toc;
    }
};


const THEMES = ['light', 'dark', 'sepia', 'forest'];

function applyTheme(name) {
    const theme = THEMES.includes(name) ? name : 'light';
    if (theme === 'light') {
        document.documentElement.removeAttribute('data-theme');
    } else {
        document.documentElement.setAttribute('data-theme', theme);
    }
    try {
        localStorage.setItem('wiki-theme', theme);
    } catch (e) { /* ignore */ }
    document.querySelectorAll('[data-theme-choice]').forEach(btn => {
        btn.setAttribute('aria-pressed', btn.dataset.themeChoice === theme ? 'true' : 'false');
    });
}

function initThemePicker() {
    let saved = 'light';
    try {
        saved = localStorage.getItem('wiki-theme') || 'light';
    } catch (e) { /* ignore */ }
    applyTheme(saved);
    document.querySelectorAll('[data-theme-choice]').forEach(btn => {
        btn.addEventListener('click', () => applyTheme(btn.dataset.themeChoice));
    });
}

function initBackToTop() {
    const button = document.getElementById('back-to-top');
    if (!button) return;

    const update = () => {
        const tallerThanScreen = document.documentElement.scrollHeight > window.innerHeight + 40;
        const scrolledDown = window.scrollY > Math.min(480, window.innerHeight * 0.75);
        button.hidden = !(tallerThanScreen && scrolledDown);
    };

    window.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update);
    button.addEventListener('click', () => {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });
    update();
}

document.addEventListener('DOMContentLoaded', async () => {
    initThemePicker();
    initBackToTop();
    Wiki.init();
    await Wiki.checkAuth();
    await Wiki.loadNav();
    Wiki.handleCurrentUrl();

    document.querySelectorAll('[data-page]').forEach(link => {
        link.addEventListener('click', event => {
            event.preventDefault();
            Wiki.navigateToPage(link.dataset.page);
        });
    });

    document.querySelectorAll('[data-special="categories"]').forEach(link => {
        link.addEventListener('click', event => {
            event.preventDefault();
            Wiki.loadCategories();
        });
    });

    const searchForm = document.getElementById('search-form');
    if (searchForm) {
        searchForm.addEventListener('submit', event => {
            event.preventDefault();
            Wiki.search(document.getElementById('search-input').value);
        });
    }

    window.addEventListener('popstate', () => Wiki.handleCurrentUrl());
});
