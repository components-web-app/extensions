const scripts = new Map<string, Promise<void>>()

export function resetScripts() {
  scripts.clear()
}

export function loadScript(url: string, failure: string, doc: Document = document): Promise<void> {
  let loading = scripts.get(url)
  if (!loading) {
    loading = new Promise<void>((resolve, reject) => {
      const script = doc.createElement('script')
      script.src = url
      script.async = true
      script.addEventListener('load', () => resolve())
      script.addEventListener('error', () => {
        scripts.delete(url)
        script.remove()
        reject(new Error(failure))
      })
      doc.head.append(script)
    })
    scripts.set(url, loading)
  }
  return loading
}
