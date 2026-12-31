import request from '@/utils/request'

/* ---------------- 内容（文章 / 页面 / 自定义类型） ---------------- */

export const getPostList = params => request({ url: '/admin/posts', method: 'get', params })

export const getPostDetail = id => request({ url: `/admin/posts/${id}`, method: 'get' })

export const createPost = data => request({ url: '/admin/posts', method: 'post', data })

export const updatePost = (id, data) => request({ url: `/admin/posts/${id}`, method: 'put', data })

export const deletePost = id => request({ url: `/admin/posts/${id}`, method: 'delete' })

/* ---------------- 回收站（W-05） ---------------- */

export const restorePost = id => request({ url: `/admin/posts/${id}/restore`, method: 'post' })

export const forceDeletePost = id => request({ url: `/admin/posts/${id}/force`, method: 'delete' })

/* ---------------- 修订版本（W-01） ---------------- */

export const getRevisions = id => request({ url: `/admin/posts/${id}/revisions`, method: 'get' })

export const getRevision = (id, revId) => request({ url: `/admin/posts/${id}/revisions/${revId}`, method: 'get' })

export const restoreRevision = (id, revId) =>
  request({ url: `/admin/posts/${id}/revisions/${revId}/restore`, method: 'post' })

/** C-04：版本对比。against=current 表示和当前内容比，也可以传另一个版本 id */
export const getRevisionDiff = (id, revId, against = 'current') =>
  request({ url: `/admin/posts/${id}/revisions/${revId}/diff`, method: 'get', params: { against } })

/* ---------------- 元数据（W-02） ---------------- */

export const getPostMeta = id => request({ url: `/admin/posts/${id}/meta`, method: 'get' })

export const savePostMeta = (id, data) => request({ url: `/admin/posts/${id}/meta`, method: 'put', data })

/* ---------------- 导出（W-11） ---------------- */

/** 导出 CSV（W-11）：返回 Blob，前端再触发下载 */
export const downloadPostsCsv = params =>
  request({ url: '/admin/posts/export', method: 'get', params, responseType: 'blob' })

/* ---------------- 内容块（结构化正文） ---------------- */

/** 块注册表：后台插入器按此渲染表单，不在前端硬编码块类型 */
export const getBlockRegistry = () => request({ url: '/admin/blocks', method: 'get' })

/** 内容导出 PDF（打样单 / 报价单），返回 Blob */
export const downloadPostPdf = (id, params) =>
  request({ url: `/admin/posts/${id}/pdf`, method: 'get', params, responseType: 'blob' })

/** 已注册的内容类型（post / page / product / 模块自定义） */
export const getPostTypes = () => request({ url: '/admin/post-types', method: 'get' })

/* ---------------- 分类 / 标签 ---------------- */

export const getTerms = params => request({ url: '/admin/terms', method: 'get', params })

export const createTerm = data => request({ url: '/admin/terms', method: 'post', data })

export const updateTerm = (id, data) => request({ url: `/admin/terms/${id}`, method: 'put', data })

export const deleteTerm = id => request({ url: `/admin/terms/${id}`, method: 'delete' })
// 分类 ↔ 标签 互转（taxonomy 迁移）
export const convertTerm = (id, data) => request({ url: `/admin/terms/${id}/convert`, method: 'post', data })

// 小工具（外观 → 小工具）：页面组件块，按区域管理
export const getWidgets = () => request({ url: '/admin/widgets', method: 'get' })
export const createWidget = data => request({ url: '/admin/widgets', method: 'post', data })
export const updateWidget = (id, data) => request({ url: `/admin/widgets/${id}`, method: 'put', data })
export const deleteWidget = id => request({ url: `/admin/widgets/${id}`, method: 'delete' })
export const toggleWidget = id => request({ url: `/admin/widgets/${id}/toggle`, method: 'post' })
export const reorderWidgets = (area, ids) => request({ url: '/admin/widgets/reorder', method: 'post', data: { area, ids } })

/* ---------------- 字段系统：内容类型 + 自定义字段 ---------------- */

export const getFields = () => request({ url: '/admin/fields', method: 'get' })
export const getFieldDefs = postType => request({ url: `/admin/fields/defs/${postType}`, method: 'get' })
export const createField = data => request({ url: '/admin/fields', method: 'post', data })
export const updateField = (id, data) => request({ url: `/admin/fields/${id}`, method: 'put', data })
export const deleteField = id => request({ url: `/admin/fields/${id}`, method: 'delete' })
export const reorderFields = (postType, ids) => request({ url: '/admin/fields/reorder', method: 'post', data: { post_type: postType, ids } })

export const createContentType = data => request({ url: '/admin/content-types', method: 'post', data })
export const updateContentType = (key, data) => request({ url: `/admin/content-types/${key}`, method: 'put', data })
export const deleteContentType = key => request({ url: `/admin/content-types/${key}`, method: 'delete' })

export const getPostFieldValues = id => request({ url: `/admin/posts/${id}/field-values`, method: 'get' })
export const savePostFieldValues = (id, values) => request({ url: `/admin/posts/${id}/field-values`, method: 'put', data: { values } })
