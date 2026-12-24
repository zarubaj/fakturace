// WYSIWYG editor HTML e-mailů (Jodit, MIT): textarea[data-html-editor] – šablony v nastavení a dialog odeslání faktury.
// Obsah se edituje v iframe (vlastní styly e-mailového layoutu), tlačítko „Zdroj“ přepne na HTML. Hodnota se
// průběžně zapisuje do původní textarea, takže formulář odchází beze změny. Zástupné symboly se vkládají přes
// textarea.htmlEditor.insert(); změna kurzoru hlásí vlastní událost html-editor-focus (Alpine v editoru šablony).
import type { Jodit as JoditType } from 'jodit';

export interface HtmlEditorHandle {
	insert(html: string): void;
	destroy(): void;
}

declare global {
	interface HTMLTextAreaElement {
		htmlEditor?: HtmlEditorHandle;
	}
}

const bodyStyle = 'body{margin:0;padding:8px;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;color:#18181b}';

let joditPromise: Promise<typeof JoditType> | undefined;

/** Jodit se načte až na stránce s editorem (dynamický import – hlavní bundle zůstává malý) */
function loadJodit(): Promise<typeof JoditType> {
	// ESM build Jodit má pluginy zvlášť (bez all.js nefunguje Zdroj, celá obrazovka, tabulky…)
	joditPromise ??= Promise.all([import('jodit'), import('jodit/esm/plugins/all.js'), import('jodit/es2021/jodit.min.css')]).then(([module]) => module.Jodit);
	return joditPromise;
}

export function initHtmlEditors(root: ParentNode): void {
	const textareas = [...root.querySelectorAll<HTMLTextAreaElement>('textarea[data-html-editor]')].filter((t) => !t.htmlEditor);
	if (textareas.length === 0) {
		return;
	}
	void loadJodit().then((Jodit) => textareas.forEach((textarea) => initOne(Jodit, textarea)));
}

function initOne(Jodit: typeof JoditType, textarea: HTMLTextAreaElement): void {
	{
		const compact = textarea.dataset.htmlEditor === 'compact';
		const editor = Jodit.make(textarea, {
			language: 'cs_cz',
			theme: document.documentElement.classList.contains('dark') ? 'dark' : 'default',
			height: compact ? 320 : 520,
			minHeight: 200,
			iframe: true,
			// standardní režim: bez doctype by šířka tabulek (width="600") ignorovala max-width a layout přetékal
			iframeDoctype: '<!DOCTYPE html>',
			iframeStyle: bodyStyle,
			editorClassName: 'html-editor-content',
			toolbarAdaptive: false,
			toolbarSticky: false,
			statusbar: false,
			showCharsCounter: false,
			showWordsCounter: false,
			showXPathInStatusbar: false,
			askBeforePasteHTML: false,
			askBeforePasteFromWord: false,
			defaultActionOnPaste: 'insert_only_text',
			buttons: compact
				? 'bold,italic,underline,|,ul,ol,|,link,hr,|,source'
				: 'bold,italic,underline,strikethrough,|,ul,ol,|,paragraph,brush,|,link,table,hr,|,undo,redo,|,source,fullsize',
			// styly e-mailového layoutu (inline) a atributy tabulek zůstávají beze změny
			cleanHTML: {
				removeEmptyElements: false,
				fillEmptyParagraph: false,
				replaceNBSP: false,
				// e-mailoví klienti tyto prvky zahodí; v editoru (iframe na originu aplikace) jen zvětšují plochu útoku
				denyTags: 'script,iframe,object,embed,form,base,meta,link',
			},
			disablePlugins: ['speech-recognize', 'ai-assistant', 'powered-by-jodit', 'image-properties', 'file', 'video', 'print', 'about', 'preview', 'spellcheck'],
		});
		textarea.htmlEditor = {
			insert(html: string): void {
				editor.s.focus();
				editor.s.insertHTML(html);
				editor.synchronizeValues();
			},
			destroy(): void {
				editor.destruct();
				delete textarea.htmlEditor;
			},
		};
		editor.e.on('focus', () => textarea.dispatchEvent(new CustomEvent('html-editor-focus', { bubbles: true, detail: textarea })));
	}
}
