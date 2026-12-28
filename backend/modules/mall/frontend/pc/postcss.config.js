// 本项目不使用 Tailwind；显式声明空 postcss 配置，
// 避免 vite 向上继承 core/postcss.config.js 里那份历史 tailwind 配置而构建失败。
export default { plugins: {} };
