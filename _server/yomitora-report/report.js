'use strict';
const form = document.querySelector('form');
if (form) {
  const image = form.elements.image;
  const preview = document.querySelector('#preview');
  const selection = document.querySelector('#selection');
  const status = document.querySelector('#image-message');
  const paste = document.querySelector('#paste');
  const en = document.documentElement.lang === 'en';
  const types = ['image/png', 'image/jpeg', 'image/webp'];
  let objectUrl;
  function showSelection() {
    if (objectUrl) URL.revokeObjectURL(objectUrl);
    objectUrl = null;
    preview.removeAttribute('src');
    selection.hidden = true;
    status.textContent = '';
    const file = image.files[0];
    if (!file) return;
    if (!types.includes(file.type) || file.size > 5 * 1024 * 1024) {
      image.value = '';
      status.textContent = en ? 'Choose a PNG, JPEG or WebP image up to 5 MB.' : '5MB以内のPNG・JPEG・WebP画像を選んでください。';
      return;
    }
    objectUrl = URL.createObjectURL(file);
    preview.src = objectUrl;
    selection.hidden = false;
  }
  function attach(file) {
    try {
      const transfer = new DataTransfer();
      transfer.items.add(file);
      image.files = transfer.files;
      if (!image.files.length) throw Error();
      showSelection();
    } catch {
      status.textContent = en ? 'Please use Choose File.' : '「ファイルを選択」から画像を追加してください。';
    }
  }
  image.addEventListener('change', showSelection);
  document.addEventListener('paste', event => {
    const file = [...event.clipboardData?.items || []].find(item => item.kind === 'file' && item.type.startsWith('image/'))?.getAsFile();
    if (file) { event.preventDefault(); attach(file); }
  });
  if (navigator.clipboard?.read) {
    paste.hidden = false;
    paste.addEventListener('click', async () => {
      try {
        for (const item of await navigator.clipboard.read()) {
          const type = item.types.find(value => types.includes(value));
          if (!type) continue;
          const blob = await item.getType(type);
          attach(new File([blob], 'screenshot.' + type.split('/')[1], {type}));
          return;
        }
        status.textContent = en ? 'Copy an image first.' : '先に画像をコピーしてください。';
      } catch {
        status.textContent = en ? 'Paste into the description or use Choose File.' : '報告欄に貼り付けるか、「ファイルを選択」を使ってください。';
      }
    });
  }
  document.querySelector('#remove').addEventListener('click', () => { image.value = ''; showSelection(); });
  const submit = document.querySelector('#submit');
  form.addEventListener('submit', () => { submit.disabled = true; submit.textContent = en ? 'Sending…' : '送信中…'; });
  window.addEventListener('pageshow', () => { submit.disabled = false; submit.textContent = en ? 'Send report' : '報告を送る'; });
}
