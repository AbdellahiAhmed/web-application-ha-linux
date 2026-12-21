/* Carrousel, horloge et journalisation des affichages — Application Web HA */
(function () {
    'use strict';

    var DUREE_AFFICHAGE = 5000; // auto-rotation toutes les 5 secondes
    var DUREE_FONDU = 400;      // doit correspondre à la transition CSS de .slide

    var images = JSON.parse(document.getElementById('donnees-images').textContent || '[]');
    var slide = document.getElementById('slide');
    var texte = document.getElementById('texte');
    var heure = document.getElementById('heure');
    var index = 0;
    var minuteur = null;

    // --- Horloge mise à jour chaque seconde ---
    function majHeure() {
        heure.textContent = new Date().toLocaleTimeString('fr-FR');
    }
    majHeure();
    setInterval(majHeure, 1000);

    if (images.length === 0) {
        return; // rien à faire défiler : index.php affiche déjà un message
    }

    // Préchargement pour éviter un écran noir au changement d'image
    images.forEach(function (img) {
        new Image().src = img.url;
    });

    // --- Enregistrement de l'affichage dans la table logs ---
    function journaliser(img) {
        var corps = new URLSearchParams({ image_id: String(img.id) });
        fetch('log_view.php', { method: 'POST', body: corps, keepalive: true })
            .catch(function () { /* un log perdu ne doit pas casser l'affichage */ });
    }

    function afficher(i) {
        index = (i + images.length) % images.length;
        var img = images[index];

        slide.style.backgroundImage = 'url("' + img.url + '")';
        texte.textContent = img.texte;
        journaliser(img);
    }

    function changer(i) {
        slide.classList.add('fondu');
        setTimeout(function () {
            afficher(i);
            slide.classList.remove('fondu');
        }, DUREE_FONDU);
        relancerRotation();
    }

    // --- Auto-rotation (suspendue quand l'onglet est caché pour ne pas fausser les logs) ---
    function relancerRotation() {
        clearInterval(minuteur);
        minuteur = images.length > 1 && !document.hidden
            ? setInterval(function () { changer(index + 1); }, DUREE_AFFICHAGE)
            : null;
    }

    document.addEventListener('visibilitychange', relancerRotation);

    // --- Navigation : boutons et clavier ---
    var boutonSuiv = document.getElementById('suivant');
    var boutonPrec = document.getElementById('precedent');
    if (boutonSuiv) boutonSuiv.addEventListener('click', function () { changer(index + 1); });
    if (boutonPrec) boutonPrec.addEventListener('click', function () { changer(index - 1); });

    document.addEventListener('keydown', function (e) {
        if (images.length < 2) return;
        if (e.key === 'ArrowRight') changer(index + 1);
        if (e.key === 'ArrowLeft') changer(index - 1);
    });

    afficher(0);
    relancerRotation();
})();
