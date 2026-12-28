// The page works without this. It adds the copy button, and switches system
// or version without a full reload.
const showCopy = () => document.querySelectorAll('[data-copy]').forEach(b => b.hidden = !navigator.clipboard);
let shown = location.search;

document.addEventListener('click', async event => {
  const copy = event.target.closest('[data-copy]');
  if (copy) {
    try {
      await navigator.clipboard.writeText(document.querySelector('.commands pre').textContent + '\n');
      copy.textContent = 'Copied';
    } catch {
      copy.textContent = 'Select the text to copy it';
    }
    setTimeout(() => copy.textContent = 'Copy commands', 2000);
    return;
  }
  const choice = event.target.closest('#install a[href^="?"]');
  if (!choice || event.ctrlKey || event.metaKey || event.shiftKey) return;
  event.preventDefault();
  const group = choice.closest('.channels') ? '.channels' : '.family';
  const search = choice.getAttribute('href').split('#')[0];
  if (!await load(search)) { location.href = choice.href; return; }
  history.pushState(null, '', search);
  shown = search;
  document.querySelector(`${group} a[aria-current]`)?.focus({preventScroll: true});
});

addEventListener('popstate', () => {
  if (location.search === shown) return;   // only the #section changed
  shown = location.search;
  load(shown || location.pathname);
});

async function load(url) {
  try {
    const answer = await fetch(url);
    if (!answer.ok) return false;
    const page = new DOMParser().parseFromString(await answer.text(), 'text/html');
    document.querySelector('#install').replaceWith(page.querySelector('#install'));
    showCopy();
    return true;
  } catch {
    return false;
  }
}
showCopy();
