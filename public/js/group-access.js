/**
 * Proyecto: acs-exam-web | Organización: A-Code Solutions
 * Módulo: group-access.js (MPW-V3 §8.6, §8.7, RF-GRU-002) - Copia el folio de acceso del grupo al portapapeles desde el modal del código QR
 */
window.copyGroupFolio = async function (folio) {
    if (!folio || !navigator.clipboard?.writeText) return false;

    try {
        await navigator.clipboard.writeText(folio);
        return true;
    } catch {
        return false;
    }
};
