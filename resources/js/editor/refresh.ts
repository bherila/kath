import type { Content } from '@puckeditor/core';

import { csrfToken } from './csrfToken';
import { toHtml } from './toHtml';

interface PostLink {
  title: string;
  url: string;
}

interface PostBlocks {
  draft: Content;
  revision: number;
  versions: { id: number; blocks: Content }[];
}

async function request(url: string, body?: object): Promise<Response> {
  const response = await fetch(url, {
    method: body ? 'PUT' : 'GET',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': csrfToken() },
    ...(body ? { body: JSON.stringify(body) } : {}),
  });
  if (!response.ok) {
    throw new Error(response.status === 409 ? 'someone is editing it' : 'the site had a problem');
  }
  return response;
}

async function refreshPost(url: string): Promise<void> {
  const { draft, revision, versions } = (await (await request(url)).json()) as PostBlocks;
  for (const { id, blocks } of versions) {
    await request(`${url}/${id}`, { html: toHtml(blocks) });
  }
  if (draft.length > 0) {
    await request(url, { html: toHtml(draft), revision });
  }
}

const button = document.querySelector<HTMLButtonElement>('#refresh');
const status = document.querySelector('#refresh-status');
const problems = document.querySelector('#refresh-problems');
const posts = JSON.parse(document.querySelector('#refresh-posts')?.textContent ?? '[]') as PostLink[];

if (button && status && problems) {
  button.disabled = posts.length === 0;
  button.addEventListener('click', () => {
    void (async () => {
      button.disabled = true;
      problems.replaceChildren();
      let done = 0;
      for (const { title, url } of posts) {
        status.textContent = `Refreshing ${title}…`;
        try {
          await refreshPost(url);
          done += 1;
        } catch (error) {
          const item = document.createElement('li');
          item.textContent = `${title}: ${error instanceof TypeError ? 'no connection' : (error as Error).message}. Try again.`;
          problems.append(item);
        }
      }
      status.textContent = `Refreshed ${done} of ${posts.length} ${posts.length === 1 ? 'post' : 'posts'}.`;
      button.disabled = false;
    })();
  });
}
