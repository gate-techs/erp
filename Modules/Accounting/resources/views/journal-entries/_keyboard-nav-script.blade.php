    // ===== Keyboard navigation (Tab / Shift+Tab / Enter) between form fields =====
    (function () {
        const form = document.getElementById('journalEntryForm');
        if (!form) return;

        let openSelect = null; // the <select> whose select2 dropdown is currently open

        function select2Of(selection) {
            return $(selection).closest('.select2-container').prev('select');
        }

        function getFocusables() {
            return $(form).find([
                'input:not([type=hidden]):not([type=file]):not([disabled]):not([readonly])',
                'textarea:not([disabled])',
                'select:not(.select2-hidden-accessible):not([disabled])',
                '.select2-selection--single',
                '#btnSaveDraft',
                '#btnSavePost'
            ].join(',')).filter(function () {
                if (!$(this).is(':visible') || $(this).is(':disabled')) return false;
                if ($(this).hasClass('select2-selection--single')) {
                    return !select2Of(this).is(':disabled');
                }
                return true;
            }).toArray();
        }

        function focusField(el, openDropdown) {
            if (!el) return;
            if ($(el).hasClass('select2-selection--single')) {
                el.focus();
                if (openDropdown) {
                    select2Of(el).select2('open');
                }
                return;
            }
            el.focus();
            if (el.tagName === 'INPUT' && typeof el.select === 'function' && el.type !== 'date') {
                try { el.select(); } catch (e) {}
            }
        }

        // Move focus forward/backward relative to a reference element.
        function moveFrom(ref, backwards) {
            const list = getFocusables();
            if (!list.length) return false;
            let idx = list.indexOf(ref);
            let target;
            if (idx === -1) {
                // Reference not in list: find nearest element by document position.
                if (backwards) {
                    target = list.slice().reverse().find(el => ref.compareDocumentPosition(el) & Node.DOCUMENT_POSITION_PRECEDING);
                } else {
                    target = list.find(el => ref.compareDocumentPosition(el) & Node.DOCUMENT_POSITION_FOLLOWING);
                }
            } else {
                target = list[idx + (backwards ? -1 : 1)];
            }
            if (!target) return false;
            focusField(target, !backwards);
            return true;
        }

        function selectionOf(select) {
            return $(select).next('.select2-container').find('.select2-selection--single')[0];
        }

        function addLineAndFocus() {
            $('#btnAddLine').trigger('click');
            const sel = $('#linesContainer tr:last .line-account').next('.select2-container').find('.select2-selection--single')[0];
            setTimeout(() => focusField(sel, true), 0);
        }

        // Track which select2 is open
        $(document).on('select2:open', 'select', function () {
            if (form.contains(this)) openSelect = this;
            // Bold font for the account dropdown list
            if ($(this).hasClass('line-account')) {
                const inst = $(this).data('select2');
                if (inst && inst.$dropdown) inst.$dropdown.find('.select2-dropdown').addBack('.select2-dropdown').addClass('account-dropdown');
            }
        });
        $(document).on('select2:close', 'select', function () {
            if (openSelect !== this) return;
            const select = this;
            openSelect = null;
            // Return focus to the select2 box so Tab continues from here
            setTimeout(function () {
                const active = document.activeElement;
                if (!active || active === document.body || $(active).closest('.select2-dropdown').length) {
                    const s = selectionOf(select);
                    if (s) s.focus();
                }
            }, 0);
        });

        // Tab inside the select2 search box: pick the highlighted option (if user typed) then move on
        // (capture phase, so it runs before select2's own handler closes the dropdown)
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Tab' || !openSelect || !$(e.target).hasClass('select2-search__field')) return;
            e.preventDefault();
            e.stopPropagation();
            const select = openSelect;
            const term = $(e.target).val();
            const highlighted = $('.select2-container--open .select2-results__option--highlighted');
            if (term && highlighted.length) {
                highlighted.trigger('mouseup');
            }
            $(select).select2('close');
            openSelect = null;
            const s = selectionOf(select);
            setTimeout(() => moveFrom(s, e.shiftKey), 0);
        }, true);

        // ----- Ctrl+S = Save & Post Immediately -----
        document.addEventListener('keydown', function (e) {
            if (!(e.ctrlKey || e.metaKey) || e.altKey || e.shiftKey) return;
            if ((e.key || '').toLowerCase() !== 's' && e.code !== 'KeyS') return;
            e.preventDefault(); // stop the browser "Save page" dialog
            if (openSelect) {
                $(openSelect).select2('close');
                openSelect = null;
            }
            const btn = document.getElementById('btnSavePost');
            if (!btn) return;
            const draftBtn = document.getElementById('btnSaveDraft');
            if (draftBtn && draftBtn.disabled) return; // already submitting
            if (btn.disabled) {
                // Entry is unbalanced: cannot post yet
                alert("{{ __('Unbalanced') }} — {{ __('Difference:') }} " + $('#differenceAmount').text());
                return;
            }
            btn.click();
        }, true);

        // ----- Arrow keys -----
        const isRtl = (document.documentElement.getAttribute('dir') || getComputedStyle(form).direction) === 'rtl';

        // A field is "pristine" until the user types in it after focusing it:
        // while pristine, Left/Right jump between fields; after typing they move the caret.
        $(form).on('focusin', 'input', function () { this.dataset.navPristine = '1'; });
        $(form).on('input', 'input', function () { this.dataset.navPristine = '0'; });

        function canLeaveHorizontally(el, forward) {
            if (el.tagName !== 'INPUT') return true; // select2 box, buttons
            if (el.type === 'date') return false;
            if (el.dataset.navPristine === '1' || el.value === '') return true;
            let start, end;
            try { start = el.selectionStart; end = el.selectionEnd; } catch (err) { start = null; }
            if (start === null || start === undefined) return false; // number inputs after editing
            const len = el.value.length;
            if (start === 0 && end === len) return true; // whole text selected
            if (start !== end) return false;
            return forward ? start === len : start === 0;
        }

        function center(el) {
            const r = el.getBoundingClientRect();
            return { x: r.left + r.width / 2, y: r.top + r.height / 2, top: r.top, bottom: r.bottom };
        }

        // Move to the nearest field visually above/below (same column when possible)
        function moveVertical(ref, up) {
            const c = center(ref);
            const candidates = getFocusables().filter(el => el !== ref).map(el => ({ el, c: center(el) }))
                .filter(o => up ? o.c.y < c.top : o.c.y > c.bottom);
            if (!candidates.length) return false;
            const nearestDy = Math.min(...candidates.map(o => Math.abs(o.c.y - c.y)));
            const rowItems = candidates.filter(o => Math.abs(Math.abs(o.c.y - c.y) - nearestDy) < 12);
            rowItems.sort((a, b) => Math.abs(a.c.x - c.x) - Math.abs(b.c.x - c.x));
            focusField(rowItems[0].el, false);
            return true;
        }

        form.addEventListener('keydown', function (e) {
            if (!['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(e.key)) return;
            if (e.ctrlKey || e.altKey || e.metaKey || e.shiftKey) return;
            const t = e.target;
            if (t.tagName === 'TEXTAREA' || t.tagName === 'SELECT') return;
            if (t.tagName === 'INPUT' && t.type === 'date') return; // keep native date editing
            if (t.tagName !== 'INPUT' && !$(t).hasClass('select2-selection--single')
                && t.id !== 'btnSaveDraft' && t.id !== 'btnSavePost') return;

            if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
                e.preventDefault(); // also stops number inputs from incrementing
                moveVertical(t, e.key === 'ArrowUp');
                return;
            }

            // Left/Right follow the visual direction of the page (RTL aware)
            const forward = isRtl ? e.key === 'ArrowLeft' : e.key === 'ArrowRight';
            if (!canLeaveHorizontally(t, forward)) return;
            e.preventDefault();
            const list = getFocusables();
            const target = list[list.indexOf(t) + (forward ? 1 : -1)];
            if (target) focusField(target, false);
        });

        // Tab / Enter within the form
        form.addEventListener('keydown', function (e) {
            const t = e.target;
            if (e.key === 'Tab') {
                if (e.ctrlKey || e.altKey || e.metaKey) return;
                if (moveFrom(t, e.shiftKey)) {
                    e.preventDefault();
                }
                return;
            }

            if (e.key === 'Enter') {
                if (t.tagName === 'TEXTAREA' || t.tagName === 'BUTTON' || t.tagName === 'A') return;
                if ($(t).hasClass('select2-selection--single')) return; // let select2 open itself
                if (t.tagName !== 'INPUT' && t.tagName !== 'SELECT') return;
                e.preventDefault();
                // Enter on the last line's description adds a new line
                if ($(t).hasClass('line-desc') && $(t).closest('tr').is('#linesContainer tr:last')) {
                    addLineAndFocus();
                    return;
                }
                moveFrom(t, e.shiftKey);
            }
        });

        // Select amount content on focus so typing replaces it
        $(document).on('focus', '#linesContainer .line-debit, #linesContainer .line-credit', function () {
            const el = this;
            setTimeout(() => { try { el.select(); } catch (e) {} }, 0);
        });

        // Keep the remove buttons out of the natural tab order
        function markRemoveButtons() {
            $('#linesContainer .btn-remove-line').attr('tabindex', '-1');
        }
        markRemoveButtons();
        new MutationObserver(markRemoveButtons).observe(document.getElementById('linesContainer'), { childList: true });
    })();
