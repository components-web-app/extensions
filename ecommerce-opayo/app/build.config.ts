import { fileURLToPath } from 'node:url'
import { createPathsMatcher, getTsconfig } from 'get-tsconfig'
import { defineBuildConfig } from 'unbuild'

function nuxtCompilerOptions() {
  const tsconfig = getTsconfig(fileURLToPath(new URL('./.nuxt', import.meta.url)))
  if (!tsconfig?.path.includes('.nuxt')) {
    throw new Error('Run `nuxt-module-build prepare` before building: the runtime is type-checked against .nuxt/tsconfig.json.')
  }
  const compilerOptions = { ...tsconfig.config.compilerOptions }
  const matchPath = createPathsMatcher(tsconfig)
  if (matchPath && compilerOptions.paths) {
    compilerOptions.paths = Object.fromEntries(Object.keys(compilerOptions.paths).map(alias => [alias, matchPath(alias)]))
  }
  return compilerOptions
}

export default defineBuildConfig({
  hooks: {
    'mkdist:entry:options'(_ctx, _entry, options) {
      options.typescript = { ...options.typescript, compilerOptions: nuxtCompilerOptions() }
    },
  },
})
