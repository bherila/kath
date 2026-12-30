import '@puckeditor/core/no-external.css';
import 'leaflet/dist/leaflet.css';
import './tags.css';
import './editor.css';

import { createRoot } from 'react-dom/client';

import { Editor, type EditorSettings } from './Editor';
import { signStyles } from './signStyles';
import { configureUploads } from './uploads';

const element = document.querySelector('#editor');
const settingsTag = document.querySelector<HTMLScriptElement>('#editor-settings');
if (element && settingsTag) {
  const settings = JSON.parse(settingsTag.text) as EditorSettings;
  configureUploads(settings.uploads);
  signStyles(document, settingsTag.nonce);
  createRoot(element).render(<Editor settings={settings} nonce={settingsTag.nonce} />);
}
