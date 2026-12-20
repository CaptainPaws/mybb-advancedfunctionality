import {basicSetup, EditorView} from 'codemirror';
import {EditorState, Transaction} from '@codemirror/state';
import {indentSelection} from '@codemirror/commands';
import {autocompletion} from '@codemirror/autocomplete';
import {syntaxTree} from '@codemirror/language';
import {lintGutter, linter} from '@codemirror/lint';
import {css} from '@codemirror/lang-css';
import {javascript} from '@codemirror/lang-javascript';
import {json} from '@codemirror/lang-json';
import {xml} from '@codemirror/lang-xml';

const russian = {
    Find:'Найти', Replace:'Заменить', next:'Далее', previous:'Назад', all:'Все',
    'match case':'Учитывать регистр', regexp:'Регулярное выражение', 'by word':'Целые слова',
    replace:'Заменить', 'replace all':'Заменить все', close:'Закрыть',
    'Go to line':'Перейти к строке', go:'Перейти', 'current match':'Текущее совпадение',
    'on line':'на строке', 'replaced match on line $':'Совпадение на строке $ заменено',
    'replaced $ matches':'Заменено совпадений: $', Diagnostics:'Диагностика',
    'No diagnostics':'Ошибок нет', 'Control character':'Управляющий символ',
    'Selection deleted':'Выделение удалено', 'Selection replaced':'Выделение заменено',
};

export function openEditor(textarea) {
    if (!textarea.isConnected || textarea.hidden) return;
    const languages = {css, javascript, json, xml};
    const language = textarea.dataset.atfExpertEditor;
    const form = textarea.form;
    const annotations = Transaction.userEvent.of('atf.refresh');
    const target = document.createElement('div');
    target.className = 'atf-expert-code';
    textarea.after(target);
    // Preserve document text in the existing form, including its CAS and
    // history integrations. JS is parsed as text and is never evaluated.
    const view = new EditorView({
        doc: textarea.value, parent: target,
        extensions: [
            basicSetup, (languages[language] ?? json)(), lintGutter(),
            EditorState.phrases.of(/^ru(?:ssian)?(?:$|[-_])/i.test(textarea.dataset.atfEditorLang) ? russian : {}),
            EditorState.readOnly.of(textarea.readOnly),
            EditorView.editable.of(!textarea.readOnly),
            EditorView.contentAttributes.of({'aria-label':textarea.getAttribute('aria-label') || ''}),
            autocompletion({override:[context => {
                const word = context.matchBefore(/[a-z0-9_.-]+/i);
                if (!word && !context.explicit) return null;
                const workspace = textarea.closest('[data-atf-workspace]');
                const tokens = [...workspace.querySelectorAll('[data-token]')].map(field => field.dataset.token);
                const components = [...workspace.querySelectorAll('[data-atf-inspector-component]')]
                    .map(node => node.dataset.atfInspectorComponent);
                if (language === 'css') components.push('.atf-text','.atf-badge','.atf-card','.atf-panel');
                return {from:word?.from ?? context.pos, options:[...new Set([...tokens,...components])]
                    .map(label => ({label,type:'constant'}))};
            }]}),
            linter(current => {
                const errors = [];
                syntaxTree(current.state).iterate({enter(node) {
                    if (node.type.isError && errors.length < 20) errors.push({
                        from:node.from,to:node.to,severity:'error',message:textarea.dataset.atfSyntax,
                    });
                }});
                return errors;
            }),
            EditorView.updateListener.of(update => {
                if (!update.docChanged || update.transactions.some(transaction => transaction.annotation(Transaction.userEvent) === 'atf.refresh')) return;
                textarea.value = update.state.doc.toString();
                textarea.dispatchEvent(new Event('input',{bubbles:true}));
            }),
        ],
    });
    textarea.hidden = true;
    textarea.addEventListener('af:atf:editor-refresh', () => {
        if (textarea.value === view.state.doc.toString()) return;
        view.dispatch({changes:{from:0,to:view.state.doc.length,insert:textarea.value},
            annotations:[annotations,Transaction.addToHistory.of(false)]});
    });
    const toolbar = textarea.closest('details')?.querySelector('[data-atf-format]') ?? form?.querySelector('[data-atf-format]');
    toolbar?.addEventListener('click', () => {
        if (language === 'json') {
            try {
                const formatted = JSON.stringify(JSON.parse(view.state.doc.toString()),null,2);
                view.dispatch({changes:{from:0,to:view.state.doc.length,insert:formatted}});
            } catch { /* Syntax diagnostics remain in the editor. */ }
        } else if (language === 'css' && /^[a-zA-Z0-9.#,:;{}\- \r\n\t]*$/.test(view.state.doc.toString())) {
            const source = view.state.doc.toString().trim();
            const formatted = source.replace(/\s*{\s*/g,' {\n  ').replace(/\s*;\s*/g,';\n  ')
                .replace(/\s*}\s*/g,'\n}\n').trimEnd();
            view.dispatch({changes:{from:0,to:view.state.doc.length,insert:formatted}});
        } else indentSelection(view);
        view.focus();
    });
    form?.querySelector('[data-atf-definition]')?.addEventListener('click', () => {
        const range = view.state.selection.main;
        const token = view.state.sliceDoc(range.from,range.to).trim().replace(/^"|"$/g,'');
        const field = [...document.querySelectorAll('[data-token]')].find(input => input.dataset.token === token);
        if (!field) return;
        document.querySelector('[data-atf-mode=advanced]')?.click();
        for (let node = field.parentElement; node; node = node.parentElement) {
            if (node.tagName === 'DETAILS') node.open = true;
        }
        field.focus();
    });
    view.focus();
}
