# tFPDF 1.33

Fuente: [Setasign/tFPDF, versión v1.33](https://github.com/Setasign/tFPDF/tree/v1.33), documentada en [FPDF: UTF-8](https://www.fpdf.org/en/script/script92.php). SHA-256 del ZIP original: `05a2629821eac4d7548d5aba84892c5a1c5dc03a1147e475085cd4d152861e67`. Se incluyen solamente el motor, lector de métricas y DejaVu Sans Condensed. El contenido de la fuente y los PDF es local; no se solicitan recursos remotos.

Motor y lector: LGPL 2.1 (`LICENSE-LGPL.txt`, con `LICENSE-GPL.txt`). Fuente: licencia incluida en `font/unifont/DejaVu_LICENSE.txt`. Se conservan los avisos originales.

Los archivos originales `tfpdf.php` y `ttfonts.php` no se modificaron. Se generaron las métricas para la fuente incluida; en `dejavusanscondensed.mtx.php` el camino a la fuente usa `__DIR__` para permitir mover la instalación. Los tres archivos de métricas se distribuyen para evitar depender de escritura en el directorio público. En producción este directorio debe ser de solo lectura para PHP.

La API no admite fuentes, imágenes, HTML o nombres de archivo proporcionados por usuarios. Las celdas de texto se envían al motor como texto UTF-8. Las actualizaciones del motor deben revisar su historial y repetir los PDF cortos/largos y los tipos de celda XLSX. `npm audit` revisa dependencias npm; este componente PHP se inventaría por separado aquí.
