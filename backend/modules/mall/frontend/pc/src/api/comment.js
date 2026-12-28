import request from '@/utils/request'

/** 某商品的公开评价列表（含评分分布） */
export const getProductComments = (productId, params = {}) =>
  request({ url: '/comments/product', method: 'get', params: { product_id: productId, ...params } })

/** 我的评价 */
export const getMyComments = params => request({ url: '/comments/my', method: 'get', params })

/** 提交评价 */
export const createComment = data => request({ url: '/comments', method: 'post', data })
