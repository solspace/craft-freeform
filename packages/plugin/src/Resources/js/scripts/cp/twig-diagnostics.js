(() => {
    async function inspect(source, context) {
        const hasTwig = context === 'resume' ? source.includes('{') : /\{[{%#]/.test(source);
        const hasNotificationTokens = context.startsWith('notification:') && source.includes('data-freeform-token');
        if ((!hasTwig && !hasNotificationTokens && context !== 'post-forwarding') || new Blob([source]).size > 65536) {
            return [];
        }

        const {data} = await Craft.sendActionRequest('POST', 'freeform/twig-diagnostics/inspect', {data: {source, context}});
        return data.warnings;
    }

    function textareaHighlights(input) {
        const mirror = document.createElement('pre');
        mirror.className = 'ff-twig-textarea-mirror';
        mirror.setAttribute('aria-hidden', 'true');
        mirror.hidden = true;
        input.parentElement.classList.add('ff-twig-textarea-wrapper');
        input.before(mirror);

        const scroll = () => {
            mirror.scrollTop = input.scrollTop;
            mirror.scrollLeft = input.scrollLeft;
        };
        const resize = () => {
            const style = getComputedStyle(input);
            for (const property of ['font', 'letterSpacing', 'lineHeight', 'padding', 'borderWidth', 'direction', 'tabSize']) {
                mirror.style[property] = style[property];
            }
            mirror.style.top = `${input.offsetTop}px`;
            mirror.style.left = `${input.offsetLeft}px`;
            mirror.style.width = `${input.clientWidth + parseFloat(style.borderLeftWidth) + parseFloat(style.borderRightWidth)}px`;
            mirror.style.height = `${input.offsetHeight}px`;
            scroll();
        };

        input.addEventListener('scroll', scroll);
        new ResizeObserver(resize).observe(input);

        return (warnings) => {
            mirror.hidden = warnings.length === 0;
            input.classList.toggle('ff-twig-textarea-marked', warnings.length > 0);
            mirror.replaceChildren();
            if (mirror.hidden) return;

            const lines = new Set(warnings.map(({line}) => line));
            const fragment = document.createDocumentFragment();
            input.value.split('\n').forEach((text, index) => {
                const row = document.createElement('span');
                row.textContent = text || '\u00a0';
                row.classList.toggle('ff-twig-textarea-line', lines.has(index + 1));
                fragment.append(row);
            });
            mirror.replaceChildren(fragment);
            resize();
        };
    }

    function focusField(names, editor, toggle) {
        const params = new URLSearchParams(window.location.search);
        const name = params.get('ffFocus');
        if (toggle && name === toggle.id) {
            requestAnimationFrame(() => {
                toggle.scrollIntoView({block: 'center'});
                toggle.focus({preventScroll: true});
            });
            return;
        }
        if (!names.includes(name)) return;

        const control = document.querySelector(`input[name="${name}"], textarea[name="${name}"]`);
        const aceEditor = editor?.input === name ? editor.instance : null;
        if (!control && !aceEditor) return;

        const line = Math.max(1, Number.parseInt(params.get('ffLine'), 10) || 1);
        requestAnimationFrame(() => {
            const target = aceEditor?.container ?? control;
            target.scrollIntoView({block: 'center'});
            if (aceEditor) {
                aceEditor.gotoLine(Math.min(line, aceEditor.session.getLength()), 0, true);
                aceEditor.focus();
                return;
            }

            control.focus({preventScroll: true});
            if (control instanceof HTMLTextAreaElement) {
                const lines = control.value.split('\n');
                const row = Math.min(line, lines.length) - 1;
                const start = lines.slice(0, row).reduce((length, text) => length + text.length + 1, 0);
                control.setSelectionRange(start, start + lines[row].length);
            }
        });
    }

    function matchSaveErrors(errorList, warnings) {
        const normalize = (message) => message.replace(/["`“”]/g, '').replace(/\s+/g, ' ').trim();
        const savedErrors = Array.from(errorList.children, (element) => {
            const text = element.cloneNode(true);
            text.querySelector('.visually-hidden')?.remove();
            return {element, message: normalize(text.textContent)};
        });
        const matchedErrors = new Set();
        const remainingWarnings = warnings.filter(({message}) => {
            const text = normalize(message);
            let duplicate = false;
            for (const error of savedErrors) {
                if (text && error.message && (error.message.endsWith(text) || text.endsWith(`. ${error.message}`))) {
                    matchedErrors.add(error.element);
                    duplicate = true;
                }
            }
            return !duplicate;
        });

        return {matchedErrors, remainingWarnings};
    }

    function attach(fields, editor, switchId, advanced = false) {
        const toggle = document.getElementById(switchId);
        const refreshFields = [];
        Object.entries(fields).forEach(([name, context]) => {
            const selector = `input[name="${name}"], textarea[name="${name}"]`;
            const input = document.querySelector(selector);
            const field = input?.closest('.field') ?? document.getElementById(`${name}-field`);
            if (!field) return;

            const aceEditor = editor?.input === name ? editor.instance : null;
            const session = aceEditor?.getSession();
            const highlightTextarea = !session && input instanceof HTMLTextAreaElement ? textareaHighlights(input) : null;
            const notice = document.createElement('div');
            notice.className = 'ff-twig-warning';
            notice.setAttribute('aria-live', 'polite');
            if (aceEditor) {
                aceEditor.container.after(notice);
            } else {
                field.append(notice);
            }

            const readSource = () => session ? session.getValue() : field.querySelector(selector)?.value ?? '';
            const allowsAdvancedTwig = () => toggle ? toggle.getAttribute('aria-checked') === 'true' : advanced;
            const savedSource = readSource() || field.querySelector('.autosuggest-container > input[disabled]')?.value || '';
            const errorList = field.querySelector(':scope > ul.errors');
            let edited = false;
            const savedDiagnostics = errorList && !allowsAdvancedTwig()
                ? inspect(savedSource, context).then((warnings) => matchSaveErrors(errorList, warnings)).catch(() => null)
                : null;

            const clearMatchedErrors = (matchedErrors) => {
                if (!matchedErrors?.size || !errorList.isConnected) return;

                matchedErrors.forEach((item) => item.remove());
                if (errorList.childElementCount) return;

                errorList.remove();
                field.classList.remove('has-errors');
                field.querySelector(':scope > .input')?.classList.remove('errors');
                const input = field.querySelector(selector);
                const describedBy = input?.getAttribute('aria-describedby');
                if (describedBy && errorList.id) {
                    const ids = describedBy.split(/\s+/).filter((id) => id && id !== errorList.id);
                    if (ids.length) {
                        input.setAttribute('aria-describedby', ids.join(' '));
                    } else {
                        input.removeAttribute('aria-describedby');
                    }
                }
            };

            let timer;
            let version = 0;
            let markers = [];
            const refresh = () => {
                const currentVersion = ++version;
                clearTimeout(timer);
                markers.forEach((marker) => session.removeMarker(marker));
                markers = [];
                notice.replaceChildren();
                highlightTextarea?.([]);
                if (allowsAdvancedTwig()) return;

                timer = setTimeout(async () => {
                    try {
                        const saved = edited ? null : await savedDiagnostics;
                        const result = saved?.remainingWarnings ?? await inspect(readSource(), context);
                        if (currentVersion !== version || !notice.isConnected) return;

                        if (edited && errorList?.isConnected) {
                            clearMatchedErrors(matchSaveErrors(errorList, result).matchedErrors);
                        }
                        highlightTextarea?.(result);
                        for (const message of new Set(result.map((warning) => warning.message))) {
                            const warning = document.createElement('p');
                            const content = document.createElement('span');
                            message.split(/`([^`]+)`/g).forEach((part, index) => {
                                if (index % 2 === 0) {
                                    content.append(part);
                                } else {
                                    const code = document.createElement('code');
                                    code.textContent = part;
                                    content.append(code);
                                }
                            });
                            warning.append(content);
                            notice.append(warning);
                        }
                        if (session) {
                            const Range = ace.require('ace/range').Range;
                            markers = result.map(({line}) => {
                                const row = Math.min(session.getLength() - 1, line - 1);
                                return session.addMarker(new Range(row, 0, row, 1), 'ff-twig-warning-line', 'fullLine');
                            });
                        }
                    } catch {
                        // Diagnostics are advisory and do not interrupt editing.
                    }
                }, 450);
            };

            const onEdit = () => {
                if (!edited && readSource() !== savedSource) {
                    edited = true;
                    void savedDiagnostics?.then((saved) => clearMatchedErrors(saved?.matchedErrors));
                }
                refresh();
            };

            if (session) {
                session.on('change', onEdit);
            } else {
                const onChange = (event) => {
                    if (event.target.matches(selector)) onEdit();
                };
                field.addEventListener('input', onChange);
                field.addEventListener('change', onChange);
            }
            refreshFields.push(refresh);
            refresh();
        });
        if (toggle) {
            new MutationObserver(() => refreshFields.forEach((refresh) => refresh()))
                .observe(toggle, {attributes: true, attributeFilter: ['aria-checked']});
        }
        focusField(Object.keys(fields), editor, toggle);
    }

    window.FreeformTwigDiagnostics = {inspect, attach, focusField};
})();
