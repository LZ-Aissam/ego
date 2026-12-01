// Mise à jour de la base de production après l'envoi FTP (migrations + catalogue d'exercices), sans saisir le code à la main.
// InfinityFree refuse curl (anti-robots en JavaScript) : un vrai Chrome sans interface passe le contrôle, puis envoie le
// formulaire de /systeme/maj avec le code de déploiement.
import puppeteer from 'puppeteer';

const url = process.env.APP_URL ?? 'https://ego.freedev.app';
const token = process.env.DEPLOY_TOKEN;
if (!token) {
    console.error('DEPLOY_TOKEN manquant');
    process.exit(1);
}

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
try {
    const page = await browser.newPage();
    await page.goto(`${url}/systeme/maj`, { waitUntil: 'networkidle2', timeout: 90000 });
    await page.waitForSelector('input[name=token]', { timeout: 60000 });
    const result = await page.evaluate(async (t) => {
        const response = await fetch('/systeme/maj', { method: 'POST', body: new URLSearchParams({ token: t }) });
        const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
        return { status: response.status, text: doc.body.innerText.trim() };
    }, token);
    console.log(result.text);
    if (result.status !== 200 || !result.text.includes('BASE À JOUR')) {
        throw new Error(`Mise à jour de la base refusée : HTTP ${result.status}`);
    }
} finally {
    await browser.close();
}
