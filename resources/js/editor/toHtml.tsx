import { type Content, Render } from '@puckeditor/core';
import { renderToStaticMarkup } from 'react-dom/server';

import { config } from './blocks';

/** The HTML readers get for these blocks. */
export function toHtml(content: Content): string {
  return renderToStaticMarkup(<Render config={config} data={{ root: {}, content }} />);
}
