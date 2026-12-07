import blueSplash from '@/assets/photos/blue-splash.webp'
import cabinSteam from '@/assets/photos/cabin-steam.webp'
import detailingSpray from '@/assets/photos/detailing-spray.webp'
import detailingWipe from '@/assets/photos/detailing-wipe.webp'
import foamWash from '@/assets/photos/foam-wash.webp'
import interiorSteam from '@/assets/photos/interior-steam.webp'
import seatSteam from '@/assets/photos/seat-steam.webp'
import washTunnel from '@/assets/photos/wash-tunnel.webp'

/**
 * Brand photography bundled with the site. These are design assets, not content: they are only used
 * as fallbacks when the admin hasn't uploaded an image for a category / service / package / banner.
 */
export const photos = { blueSplash, cabinSteam, detailingSpray, detailingWipe, foamWash, interiorSteam, seatSteam, washTunnel }

const rules: [RegExp, string][] = [
  [/interior|shampoo|upholster|seat|cabin/i, seatSteam],
  [/\bac\b|air.?con|disinfect|evaporator/i, cabinSteam],
  [/premium|vacuum/i, washTunnel],
  [/polish|wax/i, detailingWipe],
  [/ceramic|coat|correction|detail/i, detailingSpray],
  [/foam|wash|rinse|underbody/i, foamWash],
  [/tyre|tire|wheel|align|balanc/i, blueSplash],
  [/service|oil|brake|battery|maintenance|engine/i, detailingWipe],
]

/** Best-matching photo for any catalogue text (slug, name, category). */
export function photoFor(...hints: (string | null | undefined)[]): string {
  const text = hints.filter(Boolean).join(' ')
  return rules.find(([re]) => re.test(text))?.[1] ?? washTunnel
}

const sequence = [foamWash, detailingSpray, interiorSteam, blueSplash, detailingWipe, seatSteam, cabinSteam, washTunnel]
/** Deterministic pick for items with no keyword match (e.g. packages), so cards still look varied. */
export const photoAt = (i: number) => sequence[i % sequence.length]
