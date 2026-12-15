const headings = ['Product', 'Brand', 'Category', 'Unit', 'Price (PHP)', 'Stock', 'Status']
const title = 'Product Listings Report'
const filename = 'product-listings'
const priceFormat = new Intl.NumberFormat('en-PH', {
  minimumFractionDigits: 2,
  maximumFractionDigits: 2,
})

export async function downloadProductListingsExcel(rows) {
  const { default: ExcelJS } = await import('exceljs')
  const workbook = new ExcelJS.Workbook()
  const sheet = workbook.addWorksheet('Product Listings', {
    views: [{ state: 'frozen', ySplit: 4, showGridLines: false }],
    pageSetup: { orientation: 'landscape', fitToPage: true, fitToWidth: 1, fitToHeight: 0, printTitlesRow: '1:4' },
  })

  sheet.columns = [36, 24, 24, 18, 17, 12, 20].map((width) => ({
    width,
    style: { alignment: { vertical: 'middle', wrapText: true } },
  }))

  sheet.mergeCells('A1:G1')
  sheet.getCell('A1').value = title
  sheet.getCell('A1').font = { bold: true, size: 18, color: { argb: 'FF187647' } }
  sheet.getRow(1).height = 30
  sheet.mergeCells('A2:G2')
  sheet.getCell('A2').value = `Listings: ${rows.length.toLocaleString('en-PH')}`

  sheet.addTable({
    name: 'ProductListings',
    ref: 'A4',
    style: { theme: 'TableStyleMedium7', showRowStripes: true },
    columns: headings.map((name) => ({ name, filterButton: true })),
    rows,
  })
  sheet.getRow(4).height = 24
  sheet.getColumn(5).numFmt = '#,##0.00'

  const buffer = await workbook.xlsx.writeBuffer()
  download(new Blob([buffer], {
    type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  }), `${filename}.xlsx`)
}

export async function downloadProductListingsPdf(rows) {
  const [{ jsPDF }, { autoTable }] = await Promise.all([import('jspdf'), import('jspdf-autotable')])
  const doc = new jsPDF({ orientation: 'landscape', format: 'a4' })
  doc.setProperties({ title })

  autoTable(doc, {
    head: [headings],
    body: rows.map(([product, brand, category, unit, price, stock, status]) => [
      product, brand, category, unit, priceFormat.format(price), stock, status,
    ]),
    margin: { top: 32, right: 12, bottom: 16, left: 12 },
    showHead: 'everyPage',
    rowPageBreak: 'avoid',
    styles: { fontSize: 9, cellPadding: 2.5, overflow: 'linebreak' },
    headStyles: { fillColor: [24, 118, 71] },
    alternateRowStyles: { fillColor: [240, 253, 244] },
    columnStyles: {
      0: { cellWidth: 64 },
      1: { cellWidth: 42 },
      2: { cellWidth: 42 },
      3: { cellWidth: 30 },
      4: { cellWidth: 33, halign: 'right' },
      5: { cellWidth: 22, halign: 'right' },
      6: { cellWidth: 40 },
    },
    willDrawPage: () => {
      doc.setFont('helvetica', 'bold')
      doc.setFontSize(16)
      doc.setTextColor(24, 118, 71)
      doc.text(title, 12, 15)
      doc.setFont('helvetica', 'normal')
      doc.setFontSize(9)
      doc.setTextColor(55, 65, 81)
      doc.text(`Listings: ${rows.length.toLocaleString('en-PH')}`, 12, 23)
    },
    didDrawPage: ({ pageNumber }) => {
      doc.setFontSize(9)
      doc.setTextColor(55, 65, 81)
      doc.text(`Page ${pageNumber}`, 285, 201, { align: 'right' })
    },
  })

  doc.save(`${filename}.pdf`)
}

function download(blob, name) {
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = name
  document.body.appendChild(link)
  link.click()
  link.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}
