type Size = 'sm' | 'md' | 'lg'

const sizeMap: Record<Size, { pill: string; img: string }> = {
  sm: { pill: 'h-8 px-2',    img: 'h-5 w-[73px]' },
  md: { pill: 'h-10 px-2.5', img: 'h-[26px] w-[95px]' },
  lg: { pill: 'h-14 px-3',   img: 'h-9 w-[131px]' },
}

export default function Brand({
  size = 'md',
}: {
  size?: Size
  variant?: 'dark' | 'light'
  showWordmark?: boolean
}) {
  const s = sizeMap[size]
  return (
    <span className={`inline-flex items-center justify-center bg-white rounded-lg ${s.pill}`}>
      <img
        src="/readies-logo.jpg"
        alt="Readies"
        className={`${s.img} object-cover rounded`}
      />
    </span>
  )
}
