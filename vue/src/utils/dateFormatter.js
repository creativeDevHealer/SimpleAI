/**
 * Format a date string to DD.MM.YYYY format
 * @param {string|Date} dateValue - The date value to format
 * @returns {string} Formatted date string in DD.MM.YYYY format
 */
export function formatDate(dateValue) {
  if (!dateValue) return ''
  
  try {
    const date = new Date(dateValue)
    if (isNaN(date.getTime())) return ''
    
    const day = String(date.getDate()).padStart(2, '0')
    const month = String(date.getMonth() + 1).padStart(2, '0')
    const year = date.getFullYear()
    
    return `${day}.${month}.${year}`
  } catch (error) {
    console.error('Error formatting date:', error)
    return ''
  }
}

/**
 * Format a datetime string to DD.MM.YYYY HH:mm format
 * @param {string|Date} dateValue - The datetime value to format
 * @returns {string} Formatted datetime string
 */
export function formatDateTime(dateValue) {
  if (!dateValue) return ''
  
  try {
    const date = new Date(dateValue)
    if (isNaN(date.getTime())) return ''
    
    const day = String(date.getDate()).padStart(2, '0')
    const month = String(date.getMonth() + 1).padStart(2, '0')
    const year = date.getFullYear()
    const hours = String(date.getHours()).padStart(2, '0')
    const minutes = String(date.getMinutes()).padStart(2, '0')
    
    return `${day}.${month}.${year} ${hours}:${minutes}`
  } catch (error) {
    console.error('Error formatting datetime:', error)
    return ''
  }
}
