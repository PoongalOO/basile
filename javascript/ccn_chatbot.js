(function () {
  function appendMessage(container, text, type) {
    var message = document.createElement('p');
    message.className = 'ccn-chatbot__message ccn-chatbot__message--' + type;
    message.textContent = text;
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
    bloc.className = 'ccn-chatbot__sources';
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
    var toggle = root.querySelector('.ccn-chatbot__toggle');
    var panel = root.querySelector('.ccn-chatbot__panel');
    var close = root.querySelector('.ccn-chatbot__close');
    var form = root.querySelector('.ccn-chatbot__form');
    var textarea = root.querySelector('.ccn-chatbot__question');
    var messages = root.querySelector('.ccn-chatbot__messages');
    var submit = root.querySelector('.ccn-chatbot__submit');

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
            if (!response.ok) {
              throw new Error(payload.erreur || 'Erreur chatbot');
            }
            return payload;
          });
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
    var root = document.getElementById('ccn-chatbot');
    if (root) {
      initChatbot(root);
    }
  });
})();
