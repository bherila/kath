import '@puckeditor/core/no-external.css';
import './editor.css';

import { createRoot } from 'react-dom/client';

import { Editor, type EditorSettings } from './Editor';
import { signStyles } from './signStyles';

const element = document.querySelector('#editor');
const settings = document.querySelector<HTMLScriptElement>('#editor-settings');
if (element && settings) {
  signStyles(document, settings.nonce);
  createRoot(element).render(<Editor settings={JSON.parse(settings.text) as EditorSettings} nonce={settings.nonce} />);
}
