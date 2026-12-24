# 0001 – PDF přes mPDF za rozhraním PdfRenderer

**Stav:** přijato

mPDF (GPL-2.0) je pro vlastní nasazovanou aplikaci bez omezení. Volající znají jen `Application\Pdf\PdfRenderer`;
HTML vzniká z Latte šablony verze dokladu (`Pdf/v<N>`). Šablona používá jen tabulky a floaty (mPDF neumí flex/grid).
Gotenberg lze doplnit jako druhou implementaci bez změny volajících.
