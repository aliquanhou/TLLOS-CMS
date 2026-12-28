import request from '@/utils/request'

export const getPatternCategories = () => request({ url: '/patterns/categories', method: 'get' })
export const getPatternStats = () => request({ url: '/patterns/stats', method: 'get' })
export const getMyPatterns = () => request({ url: '/patterns/mine', method: 'get' })
