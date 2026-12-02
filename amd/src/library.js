// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * A javascript module to handle requests for library question info
 * and to import questions.
 *
 * @module     qtype_stack/library
 * @copyright  2024 The University of Edinburgh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([
    'core/ajax',
    'core_filters/events'
], function(
    Ajax,
    CustomEvents
) {

    let courseId = null;
    let categoryId = null;
    let cacheId = null;
    let libraryDiv = null;
    let rawDiv = null;
    let variablesDiv = null;
    let descriptionDiv = null;
    let importListDiv = null;
    let importSuccessDiv = null;
    let importFailureDiv = null;
    let importSuccessFileDiv = null;
    let importFailureFileDiv = null;
    let displayedDiv = null;
    let quizLink = null;
    let dashLink = null;
    let errorDiv = null;
    let errorDetailsDiv = null;
    let currentPath = null;
    let metaDiv = null;
    let page = 0;

    /** Where the browser remembers the display of the hits. */
    const VIEW_KEY = 'qtype_stack_library_view';

    /** Hits per page of an ATLAS search. */
    const PAGE_SIZE = 20;

    /**
     * Narrow the folder tree to files whose name contains the text typed, opening the folders they are in.
     *
     * @param {HTMLInputElement} input the filter box
     */
    function filterTree(input) {
        const text = input.value.trim().toLowerCase();
        document.querySelectorAll('.stack-library-file-list .library-file-link').forEach(link => {
            link.parentElement.hidden = text !== '' && !link.textContent.toLowerCase().includes(text);
        });
        // Deepest folders first, so a folder knows whether anything below it is still shown.
        Array.from(document.querySelectorAll('.stack-library-file-list .collapse')).reverse().forEach(folder => {
            const hasMatch = Array.from(folder.querySelectorAll('.library-file-link'))
                .some(link => !link.parentElement.hidden);
            folder.parentElement.hidden = text !== '' && !hasMatch;
            // Only close again what the filter opened, never a folder the user opened.
            if (text !== '' && hasMatch && !folder.classList.contains('show')) {
                folder.classList.add('show');
                folder.dataset.filterOpened = '1';
            } else if (text === '' && folder.dataset.filterOpened) {
                folder.classList.remove('show');
                delete folder.dataset.filterOpened;
            }
        });
    }

    /**
     * Show the ATLAS hits that pass the metadata filters, one page at a time.
     */
    function showResults() {
        // Values within a group widen (or), groups narrow each other (and).
        const groups = Array.from(document.querySelectorAll('.stack-library-filter-group'));
        const chosen = groups.map(group => Array.from(group.querySelectorAll('input:checked')).map(input => input.value));
        const cards = Array.from(document.querySelectorAll('.stack-library-result'));
        const cardValues = cards.map(card => groups.map(group => (card.dataset[group.dataset.key] || '').split('|')));
        const passes = (values, skip) => chosen.every((wanted, i) =>
            i === skip || !wanted.length || wanted.some(value => values[i].includes(value)));
        const matching = cards.filter((card, i) => {
            card.hidden = true;
            return passes(cardValues[i], -1);
        });
        // The count of a value says how many hits choosing it would show, given the other groups.
        groups.forEach((group, g) => group.querySelectorAll('label').forEach(label => {
            const input = label.querySelector('input');
            const count = cardValues.filter(values => passes(values, g) && values[g].includes(input.value)).length;
            label.querySelector('.stack-library-filter-count').textContent = count;
            label.classList.toggle('stack-library-filter-zero', count === 0 && !input.checked);
        }));
        const reset = document.querySelector('.stack-library-filter-reset');
        if (reset) {
            reset.hidden = chosen.every(wanted => !wanted.length);
        }
        const pages = Math.max(1, Math.ceil(matching.length / PAGE_SIZE));
        page = Math.min(Math.max(page, 0), pages - 1);
        matching.slice(page * PAGE_SIZE, (page + 1) * PAGE_SIZE).forEach(card => {
            card.hidden = false;
            // A screenshot is only asked for once its card is shown. A hit without one shows a placeholder,
            // so all cards keep the same shape.
            const img = card.querySelector('img[data-src]');
            if (img) {
                img.addEventListener('error', () => {
                    img.nextElementSibling.hidden = false;
                    img.remove();
                });
                img.src = img.dataset.src;
                delete img.dataset.src;
            }
        });
        document.querySelector('.stack-library-shown').textContent = matching.length;
        document.querySelector('.stack-library-nomatch').hidden = matching.length > 0;
        document.querySelector('.stack-library-pager').hidden = pages === 1;
        document.querySelector('.stack-library-page').textContent = (page + 1) + ' / ' + pages;
        document.querySelector('.stack-library-prev').disabled = page === 0;
        document.querySelector('.stack-library-next').disabled = page === pages - 1;
    }

    /**
     * Mark the words of the search in the titles and descriptions of the hits.
     *
     * @param {string} search the search as typed
     */
    function markSearchWords(search) {
        const words = search.split(/\s+/).map(word => word.replace(/^[-"]+|"+$/g, '')).filter(word => word.length > 1);
        if (!words.length) {
            return;
        }
        const pattern = new RegExp('(' + words.map(word => word.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|') + ')', 'giu');
        document.querySelectorAll('.stack-library-result .library-file-link, .stack-library-result-description')
            .forEach(el => {
                // Odd parts of the split are the words found. Built from text nodes, so no markup is parsed.
                const parts = el.textContent.split(pattern);
                if (parts.length === 1) {
                    return;
                }
                el.replaceChildren(...parts.map((part, i) => {
                    if (i % 2 === 0) {
                        return document.createTextNode(part);
                    }
                    const mark = document.createElement('mark');
                    mark.textContent = part;
                    return mark;
                }));
            });
    }

    /**
     * Open the detail view for the whole collection: its questions listed, ready to import in one go.
     */
    function showCollection() {
        const collection = document.querySelector('.stack-library-collection');
        currentPath = collection.dataset.filepath;
        displayedDiv.textContent = collection.querySelector('.stack-library-collection-title').textContent;
        const list = document.createElement('ol');
        document.querySelectorAll('.stack-library-result .library-file-link').forEach(link => {
            const item = document.createElement('li');
            item.textContent = link.textContent.trim();
            list.appendChild(item);
        });
        const description = collection.querySelector('.stack-library-collection-description');
        libraryDiv.replaceChildren(...(description ? [description.cloneNode(true)] : []), list);
        document.querySelectorAll('.library-secondary-info').forEach(el => el.setAttribute('hidden', true));
        document.querySelector('.stack-library-collection-options').hidden = false;
        document.querySelector('.library-import-link').removeAttribute('disabled');
        showDetail(true);
    }

    /**
     * Swap between the list (search, hits, filters) and the detail view (preview, import, metadata).
     *
     * @param {boolean} detail show the detail view?
     */
    function showDetail(detail) {
        document.querySelector('.stack-library-browse').hidden = detail;
        document.querySelector('.stack-library-detailview').hidden = !detail;
        if (detail) {
            window.scrollTo(0, 0);
        } else {
            const active = document.querySelector('.library-file-link.active');
            if (active) {
                active.scrollIntoView({block: 'center'});
                active.focus();
            }
        }
    }

    /**
     * Wire the search box of the folder tree, or the filters and pager of an ATLAS result list.
     */
    function setupList() {
        document.querySelector('.stack-library-back').addEventListener('click', () => showDetail(false));
        const treeFilter = document.querySelector('.stack-library-tree-filter');
        if (treeFilter) {
            treeFilter.addEventListener('input', () => filterTree(treeFilter));
        }
        if (!document.querySelector('.stack-library-pager')) {
            return;
        }
        const turn = step => {
            page += step;
            showResults();
            document.querySelector('.stack-library-results').scrollIntoView();
        };
        document.querySelector('.stack-library-prev').addEventListener('click', () => turn(-1));
        document.querySelector('.stack-library-next').addEventListener('click', () => turn(1));
        document.querySelectorAll('.stack-library-filter').forEach(el => {
            el.addEventListener('change', () => {
                page = 0;
                showResults();
            });
        });
        const reset = document.querySelector('.stack-library-filter-reset');
        if (reset) {
            reset.addEventListener('click', () => {
                document.querySelectorAll('.stack-library-filter:checked').forEach(input => {
                    input.checked = false;
                });
                page = 0;
                showResults();
            });
        }
        // The display of the hits (tiles, list, compact) is remembered in this browser.
        const results = document.querySelector('.stack-library-results');
        const setView = view => {
            document.querySelectorAll('.stack-library-views [data-view]').forEach(button => {
                const on = button.dataset.view === view;
                button.classList.toggle('active', on);
                button.setAttribute('aria-pressed', on);
                results.classList.toggle('stack-library-view-' + button.dataset.view, on);
            });
        };
        document.querySelectorAll('.stack-library-views [data-view]').forEach(button => {
            button.addEventListener('click', () => {
                setView(button.dataset.view);
                try {
                    localStorage.setItem(VIEW_KEY, button.dataset.view);
                } catch (e) {
                    // Without storage the choice lasts for this page only.
                }
            });
        });
        let view = 'tiles';
        try {
            view = localStorage.getItem(VIEW_KEY) || view;
        } catch (e) {
            // Storage blocked: start with tiles.
        }
        setView(['tiles', 'list', 'compact'].includes(view) ? view : 'tiles');
        const collectionImport = document.querySelector('.stack-library-collection-import');
        if (collectionImport) {
            collectionImport.addEventListener('click', showCollection);
        }
        markSearchWords(document.querySelector('.stack-library-results').dataset.search);
        showResults();
    }

    /**
     * Escape text before inserting it into innerHTML.
     *
     * @param {string} text text to escape
     * @returns {string} escaped text
     */
    function escapeHtml(text) {
        return String(text || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    /**
     * Sets up event listeners.
     *
     */
    function setup() {
        libraryDiv = document.querySelector('.stack_library_display');
        rawDiv = document.querySelector('.stack_library_raw_display');
        variablesDiv = document.querySelector('.stack_library_variables_display');
        importListDiv = document.querySelector('.stack-library-imported-list');
        displayedDiv = document.querySelector('.stack_library_selected_question');
        descriptionDiv = document.querySelector('.stack_library_description_display');
        metaDiv = document.querySelector('.stack_library_meta_display');
        errorDiv = document.querySelector('.stack-library-error');
        errorDetailsDiv = document.querySelector('.stack-library-error-details');
        importSuccessDiv = document.querySelector('.stack-library-import-success');
        importFailureDiv = document.querySelector('.stack-library-import-failure');
        importSuccessFileDiv = document.querySelector('.stack-library-import-success-file');
        importFailureFileDiv = document.querySelector('.stack-library-import-failure-file');
        dashLink = document.querySelector('#dashboard-link-holder').innerHTML.trim();
        quizLink = document.querySelector('#quiz-link-holder').innerHTML.trim();
        dashLink = dashLink.includes('?') ? dashLink = dashLink + '&questionid=' : dashLink = dashLink + '?questionid=';
        loading(true);
        const linksArray = document.querySelectorAll('.library-file-link');
        linksArray.forEach(function(elem) {
            elem.addEventListener('click', libraryRender);
        });
        courseId = document.querySelector('[data-id="stack_library_course_id"]').getAttribute('data-value');
        cacheId = document.querySelector('[data-id="stack_cache_id"]').getAttribute('data-value');
        const importButton = document.querySelector('.library-import-link');
        importButton.addEventListener('click', ()=>libraryImport(false));
        const importFolderButton = document.querySelector('.library-import-link-folder');
        importFolderButton.addEventListener('click', ()=>libraryImport(true));
        // Remove number of questions from category dropdown as we're not
        // updating them and that will confuse users.
        const catOptions = document.querySelectorAll('#id_category option');
        for (let option of catOptions) {
            let optionText = option.text;
            const sections = optionText.split('(');
            if (sections.length > 1) {
                if (sections[0] || sections.length > 2) {
                    sections.pop();
                    option.text = sections.join('(');
                }
            }
        }
        setupList();
        loading(false);
        // An ATLAS-ID that names one question opens it at once.
        const results = document.querySelector('.stack-library-results');
        if (results && results.dataset.autoopen) {
            results.querySelector('.library-file-link').click();
        }
    }

    /**
     * Performs AJAX call to Moodle to get info on a question when
     * a link containing the questions filename is clicked.
     *
     * @param {object} e the click event triggering the function call.
     */
    function libraryRender(e) {
        const link = e.currentTarget;
        let filepath = link.getAttribute('data-filepath');
        currentPath = filepath;
        document.querySelectorAll('.library-file-link.active, .stack-library-result.active')
            .forEach(el => el.classList.remove('active'));
        link.classList.add('active');
        const card = link.closest('.stack-library-result');
        if (card) {
            card.classList.add('active');
        }
        // The list gives way to the detail view; the old preview must not show under the new title.
        displayedDiv.textContent = link.textContent.trim();
        libraryDiv.replaceChildren();
        document.querySelectorAll('.library-secondary-info').forEach(el => el.setAttribute('hidden', true));
        const collectionOptions = document.querySelector('.stack-library-collection-options');
        if (collectionOptions) {
            collectionOptions.hidden = true;
        }
        showDetail(true);
        loading(true);
        categoryId = Number(document.getElementById('id_category').value.split(',')[0]);
        Ajax.call([{
            methodname: 'qtype_stack_library_render',
            args: {category: categoryId, filepath: filepath, cacheid: cacheId, apikey: ''},
            done: function(response) {
                loading(false);
                libraryDiv.innerHTML = response.questionrender;
                for (const iframe of response.iframes) {
                    require(['qtype_stack/stackjsvle'],
                        function(stackjsvle,) {
                            stackjsvle.create_iframe(
                                iframe.iframeid,
                                iframe.content,
                                iframe.targetdivid,
                                iframe.title,
                                iframe.scrolling,
                                iframe.evil
                            );
                        });
                  }
                // Source as written: the <pre> keeps the author's line breaks.
                rawDiv.textContent = (response.questiontext || '').trim();
                rawDiv.parentElement.hidden = !rawDiv.textContent;
                descriptionDiv.textContent = response.questiondescription;
                variablesDiv.textContent = (response.questionvariables || '').trim();
                variablesDiv.parentElement.hidden = !variablesDiv.textContent;
                // An ATLAS hit has no file name; its id stands in the metadata.
                displayedDiv.innerHTML = escapeHtml(response.questionname) + (card ? '' :
                    ' <small class="text-muted">' + escapeHtml(filepath.split('/').pop()) + '</small>');
                const meta = card ? card.querySelector('.stack-library-meta') : null;
                metaDiv.replaceChildren(...(meta ? [meta.cloneNode(true)] : []));
                if (meta) {
                    metaDiv.firstChild.hidden = false;
                }
                descriptionDiv.parentElement.hidden = !response.questiondescription;
                document.querySelectorAll('.library-secondary-info')
                    .forEach(el => el.removeAttribute('hidden'));
                document.querySelector('.library-import-link').removeAttribute('disabled');
                if (filepath.endsWith('_quiz.json')) {
                    document.querySelector('.stack-library-category-holder').setAttribute('hidden', true);
                    document.querySelector('.stack-library-course').removeAttribute('hidden');
                } else {
                    document.querySelector('.stack-library-course').setAttribute('hidden', true);
                    document.querySelector('.stack-library-category-holder').removeAttribute('hidden');
                    if (cacheId !== 'nrwsearch') {
                        document.querySelector('.library-import-link-folder').removeAttribute('disabled');
                    }
                }
                // This fires the Maths filters for content in the validation div.
                CustomEvents.notifyFilterContentUpdated(libraryDiv);
            },
            fail: function(response) {
                loading(false);
                errorDetailsDiv.textContent = response.message || '';
                errorDiv.hidden = false;
            }
        }]);
    }

    /**
     * Performs AJAX call to Moodle to import a question.
     *
     * @param {boolean} isFolder is this a request to load the whole folder
     */
    function libraryImport(isFolder) {
        if (!currentPath) {
            return;
        }
        const filepath = currentPath;
        loading(true);
        categoryId = Number(document.getElementById('id_category').value.split(',')[0]);
        Ajax.call([{
            methodname: 'qtype_stack_library_import',
            args: {
                courseid: courseId,
                category: categoryId,
                filepath: filepath,
                isfolder: (isFolder) ? 1 : 0,
                cacheid: cacheId,
                apikey: ''
            },
            done: function(response) {
                loading(false);
                for (const currentQuestion of response) {
                    if (currentQuestion.success) {
                        importListDiv.hidden = false;
                        let currentDashLink = dashLink + currentQuestion.questionid;
                        if (currentQuestion.isstack) {
                            importListDiv.innerHTML += '<br>' + '<a target="_blank" href="'
                                + currentDashLink + '">' + escapeHtml(currentQuestion.questionname) + '</a>';
                        } else if (currentQuestion.filename.endsWith('_quiz.json')) {
                            importListDiv.innerHTML += '<br>' + '<a target="_blank" href="'
                                + quizLink + '?id=' + currentQuestion.questionid + '">'
                                + escapeHtml(currentQuestion.questionname) + '</a>';
                        } else {
                            importListDiv.innerHTML += '<br>' + escapeHtml(currentQuestion.questionname);
                        }
                        importSuccessFileDiv.innerHTML += '<br>' +
                            escapeHtml(currentQuestion.filename.split('/').pop()) + ' --> ' +
                            escapeHtml(currentQuestion.questionname);
                        importSuccessDiv.removeAttribute('hidden');
                    } else {
                        importFailureFileDiv.innerHTML += '<br>' +
                            escapeHtml(currentQuestion.filename.split('/').pop());
                        importFailureDiv.removeAttribute('hidden');
                    }
                }
            },
            fail: function(response) {
                loading(false);
                errorDetailsDiv.textContent = response.message || '';
                errorDiv.hidden = false;
            }
        }]);
    }

    /**
     * Disable/enable features before/after loading.
     *
     * @param {boolean} isLoading Is an AJAX call taking place?
     */
    function loading(isLoading) {
        errorDiv.hidden = true;
        if (isLoading) {
            document.querySelector('.loading-display').removeAttribute('hidden');
            document.querySelector('.library-import-link').setAttribute('disabled', 'disabled');
            document.querySelector('.library-import-link-folder').setAttribute('disabled', 'disabled');
            document.querySelectorAll('.library-file-link').forEach(el => el.setAttribute('disabled', 'disabled'));
            importSuccessFileDiv.innerHTML = '';
            importSuccessDiv.setAttribute('hidden', true);
            importFailureFileDiv.innerHTML = '';
            importFailureDiv.setAttribute('hidden', true);
        } else {
            document.querySelector('.loading-display').setAttribute('hidden', true);
            document.querySelectorAll('.library-file-link').forEach(el => el.removeAttribute('disabled'));
        }
    }

    /** Export our entry point. */
    return {
        setup: setup
    };
});
