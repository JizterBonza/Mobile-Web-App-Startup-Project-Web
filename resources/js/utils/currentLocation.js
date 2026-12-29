/**
 * Browser geolocation for map centering.
 * Resolves to { lat, lng } or rejects when permission is denied or unavailable.
 */
export function requestCurrentPosition(highAccuracy = true) {
  return new Promise((resolve, reject) => {
    if (typeof navigator === 'undefined' || !navigator.geolocation) {
      reject(new Error('Geolocation is unavailable'))
      return
    }

    navigator.geolocation.getCurrentPosition(
      (position) => {
        const lat = position.coords.latitude
        const lng = position.coords.longitude
        if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
          reject(new Error('Invalid coordinates'))
          return
        }
        resolve({ lat, lng })
      },
      (error) => {
        if (highAccuracy && (error.code === 2 || error.code === 3)) {
          resolve(requestCurrentPosition(false))
        } else {
          reject(error)
        }
      },
      { enableHighAccuracy: highAccuracy, timeout: 10000, maximumAge: 0 },
    )
  })
}

export function locationFailureMessage(error) {
  if (window.isSecureContext === false) return 'Open this page over HTTPS to use your location.'
  if (error.code === 1) return 'Allow location access in your browser and device settings, then reopen the map.'
  return 'Could not find your location. Check device location services or select the area manually.'
}
