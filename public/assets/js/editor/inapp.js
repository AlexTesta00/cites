// Browser interni delle app (Instagram, TikTok, Facebook…): di solito non scaricano i file e non lo dicono.

const SIGNS = /Instagram|FBAN|FBAV|FB_IAB|Barcelona|musical_ly|BytedanceWebview|TikTok|trill|LinkedInApp|Snapchat|Twitter|\[Pinterest|; wv\)/i;

export const isInAppBrowser = (userAgent = navigator.userAgent) => SIGNS.test(userAgent);

const readAsDataUrl = (blob) =>
  new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(reader.result);
    reader.onerror = () => reject(reader.error);
    reader.readAsDataURL(blob);
  });

/**
 * Indirizzi delle immagini da mostrare. Con "data:" l'app che ospita la pagina può salvarle tenendole premute;
 * con "blob:" su Android non ci arriva. Se pesano troppo si torna a "blob:".
 */
export async function imageUrls(files) {
  const size = files.reduce((sum, file) => sum + file.blob.size, 0);
  if (size > 24e6) return files.map((file) => URL.createObjectURL(file.blob));
  return Promise.all(files.map((file) => readAsDataUrl(file.blob)));
}
