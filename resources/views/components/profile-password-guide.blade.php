<aside class="profile-card space-y-5" aria-labelledby="profile-password-guide">
    <h2 id="profile-password-guide" class="profile-heading"><x-icon name="lock" />Jelszóbiztonság</h2>
    <section class="space-y-2 text-sm text-gray-600">
        <h3 class="font-semibold text-gray-900">Jelszókövetelmények</h3>
        <p>Legalább {{ \App\Support\PasswordPolicy::MIN }} karaktert adj meg. Hosszú jelszót vagy jelmondatot is használhatsz.</p>
        <p>Nincs kötelező kisbetű-, nagybetű-, szám- és speciáliskarakter-kombináció. A rendszer a tiltólistája és a jelszószabályai alapján szűri a könnyen kitalálható jelszavakat.</p>
    </section>
    <section class="space-y-2 text-sm text-gray-600">
        <h3 class="font-semibold text-gray-900">Egyedi jelszó minden szolgáltatáshoz</h3>
        <p>Válassz hosszú, nehezen kitalálható jelszót. Jelszókezelő segíthet az egyedi jelszavak tárolásában. Ne oszd meg a jelszavadat másokkal.</p>
        <p>Feltételezett illetéktelen hozzáférés esetén módosítsd a jelszavadat. Az erősségmérő tájékoztató becslés, nem biztonsági garancia.</p>
    </section>
    <section class="space-y-2 border-t border-gray-100 pt-4 text-sm text-gray-600">
        <h3 class="font-semibold text-gray-900">Mi történik jelszócsere után?</h3>
        <p>A korábbi munkamenetek érvényüket vesztik. Ebben a böngészőben a munkameneted megújul; aktív kétlépcsős hitelesítésnél friss hitelesítőkódot kérhetünk.</p>
    </section>
</aside>
