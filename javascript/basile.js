(function () {
  // Les IA répondent souvent en Markdown : afficher le gras et les titres en <strong>.
  // Seuls des nœuds texte sont créés, le HTML éventuel de la réponse n'est jamais interprété.
  function appendTexteFormate(element, text) {
    var motif = /^#{1,6}[ \t]+(.+)$|\*\*(?=\S)([^\n]*?\S)\*\*/gm;
    var position = 0;
    var trouve;
    while ((trouve = motif.exec(text)) !== null) {
      element.appendChild(document.createTextNode(text.slice(position, trouve.index)));
      var gras = document.createElement('strong');
      gras.textContent = trouve[1] ? trouve[1].replace(/\*\*/g, '') : trouve[2];
      element.appendChild(gras);
      position = motif.lastIndex;
    }
    element.appendChild(document.createTextNode(text.slice(position)));
  }

  function appendMessage(container, text, type) {
    var message = document.createElement('p');
    message.className = 'basile__message basile__message--' + type;
    if (type === 'bot') {
      appendTexteFormate(message, text);
    } else {
      message.textContent = text;
    }
    container.appendChild(message);
    container.scrollTop = container.scrollHeight;
  }

  function appendSources(container, sources, label) {
    var liens = (sources || []).filter(function (source) {
      return /^https?:\/\//i.test(source.url);
    });
    if (!liens.length) {
      return;
    }

    var bloc = document.createElement('div');
    bloc.className = 'basile__sources';
    var titre = document.createElement('strong');
    titre.textContent = label;
    bloc.appendChild(titre);

    var liste = document.createElement('ul');
    liens.forEach(function (source) {
      var item = document.createElement('li');
      var lien = document.createElement('a');
      lien.href = source.url;
      lien.textContent = source.titre || source.url;
      item.appendChild(lien);
      liste.appendChild(item);
    });
    bloc.appendChild(liste);
    container.appendChild(bloc);
    container.scrollTop = container.scrollHeight;
  }

  function initChatbot(root) {
    var endpoint = root.getAttribute('data-endpoint');
    var toggle = root.querySelector('.basile__toggle');
    var panel = root.querySelector('.basile__panel');
    var close = root.querySelector('.basile__close');
    var form = root.querySelector('.basile__form');
    var textarea = root.querySelector('.basile__question');
    var messages = root.querySelector('.basile__messages');
    var submit = root.querySelector('.basile__submit');

    function openPanel() {
      panel.hidden = false;
      toggle.setAttribute('aria-expanded', 'true');
      textarea.focus();
    }

    function closePanel() {
      panel.hidden = true;
      toggle.setAttribute('aria-expanded', 'false');
      toggle.focus();
    }

    toggle.addEventListener('click', function () {
      if (panel.hidden) {
        openPanel();
      } else {
        closePanel();
      }
    });

    close.addEventListener('click', closePanel);

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      var question = textarea.value.trim();
      if (!question) {
        return;
      }

      appendMessage(messages, question, 'user');
      textarea.value = '';
      submit.disabled = true;

      var body = new URLSearchParams();
      body.set('question', question);

      fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
        },
        body: body.toString()
      })
        .then(function (response) {
          return response.json().then(function (payload) {
            return { ok: response.ok, payload: payload };
          });
        })
        .catch(function () {
          // Réseau coupé, ou page HTML renvoyée par SPIP (jeton expiré par exemple)
          return { ok: false, payload: {} };
        })
        .then(function (resultat) {
          if (!resultat.ok) {
            throw new Error(resultat.payload.erreur || root.getAttribute('data-label-erreur'));
          }
          return resultat.payload;
        })
        .then(function (payload) {
          appendMessage(messages, payload.reponse || '', 'bot');
          appendSources(messages, payload.sources, root.getAttribute('data-label-sources') || 'Sources');
        })
        .catch(function (error) {
          appendMessage(messages, error.message, 'error');
        })
        .finally(function () {
          submit.disabled = false;
          textarea.focus();
        });
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    var root = document.getElementById('basile');
    if (root) {
      initChatbot(root);
    }
  });
})();
